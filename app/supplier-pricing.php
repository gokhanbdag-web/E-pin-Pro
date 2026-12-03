<?php
declare(strict_types=1);
require_once __DIR__.'/supplier-sync.php';

function supplier_pricing_number($value,float $max,int $scale): float
{
    if(!is_string($value)&&!is_int($value))throw new InvalidArgumentException('Sayısal değer gerekli.');
    if(!preg_match('/^[0-9]+(?:\.[0-9]{1,'.$scale.'})?$/D',(string)$value)||(float)$value>$max)throw new InvalidArgumentException('Geçersiz sayısal değer.');
    return (float)$value;
}

function supplier_pricing_calculate(string $cost,string $rate,array $rule): array
{
    $base=supplier_pricing_number($cost,999999999999,4)*supplier_pricing_number($rate,9999999999,6);
    if($base<=0)throw new RuntimeException('Pozitif maliyet ve kur gerekli.');
    $percent=supplier_pricing_number($rule['percent'],10000,4);
    $fixed=supplier_pricing_number($rule['fixed_profit'],9999999999,2);
    $minimum=supplier_pricing_number($rule['minimum_profit'],9999999999,2);
    $step=supplier_pricing_number($rule['rounding_step'],9999999999,2);
    if($step<0.01)throw new RuntimeException('Yuvarlama adımı geçersiz.');
    $target=$base+max($base*$percent/100+$fixed,$minimum);
    if(!is_finite($target)||$target>9999999999.99)throw new RuntimeException('Satış fiyatı sınırı aşıldı.');
    // Round upward in integer cents; tolerate only floating point representation noise.
    $cents=(int)ceil($target*100-0.0000001);
    $stepCents=(int)round($step*100);
    $price=intdiv($cents+$stepCents-1,$stepCents)*$stepCents;
    if($price>999999999999)throw new RuntimeException('Satış fiyatı sınırı aşıldı.');
    return ['cost_try'=>number_format($base,4,'.',''),'price'=>number_format($price/100,2,'.','')];
}

function supplier_pricing_rule(PDO $pdo,array $row): array
{
    $q=$pdo->prepare('SELECT * FROM supplier_margin_rules WHERE scope=? AND scope_id=?');
    foreach(['product'=>$row['product_id'],'category'=>$row['category_id'],'supplier'=>$row['supplier_id'],'global'=>0] as $scope=>$id){
        if($scope!=='global'&&!$id)continue;
        $q->execute([$scope,$id]);$rule=$q->fetch(PDO::FETCH_ASSOC);
        if($rule)return $rule;
    }
    throw new RuntimeException('Kâr kuralı tanımlanmamış.');
}

function supplier_pricing_preview(PDO $pdo,int $mapping,bool $lock=false): array
{
    $q=$pdo->prepare('SELECT m.id,m.product_id,m.supplier_id,p.category_id,p.price,p.status AS product_status,q.cost,q.currency,q.checked_at,q.status,q.available_quantity FROM supplier_products m JOIN products p ON p.id=m.product_id JOIN supplier_quotes q ON q.supplier_product_id=m.id LEFT JOIN supplier_variant_links vl ON vl.supplier_product_id=m.id WHERE vl.supplier_product_id IS NULL AND m.id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$mapping]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row||!supplier_quote_available($row,time())||$row['product_status']!=='draft')throw new RuntimeException('Güncel stoklu taslak ürün gerekli.');
    $rate='1';
    if($row['currency']!=='TRY'){
        $q=$pdo->prepare('SELECT try_rate FROM supplier_fx_rates WHERE currency=? AND updated_at BETWEEN UTC_TIMESTAMP()-INTERVAL 24 HOUR AND UTC_TIMESTAMP()');
        $q->execute([$row['currency']]);$rate=$q->fetchColumn();
        if($rate===false)throw new RuntimeException('Güncel döviz kuru gerekli.');
    }
    $rule=supplier_pricing_rule($pdo,$row);
    return array_merge($row,supplier_pricing_calculate($row['cost'],(string)$rate,$rule),['old_price'=>$row['price'],'rule_scope'=>$rule['scope']]);
}

function supplier_pricing_apply(PDO $pdo,int $mapping,string $expectedPrice): array
{
    $pdo->beginTransaction();
    try{
        $result=supplier_pricing_preview($pdo,$mapping,true);
        if($result['price']!==$expectedPrice)throw new RuntimeException('Fiyat değişti; yeniden önizleyin.');
        if($result['old_price']!==$result['price']){
            $pdo->prepare("UPDATE products SET price=? WHERE id=? AND status='draft'")->execute([$result['price'],$result['product_id']]);
            $pdo->prepare('INSERT INTO supplier_retail_history(product_id,supplier_product_id,old_price,new_price,cost_try,rule_scope) VALUES(?,?,?,?,?,?)')->execute([$result['product_id'],$mapping,$result['old_price'],$result['price'],$result['cost_try'],$result['rule_scope']]);
        }
        $pdo->commit();return $result;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
