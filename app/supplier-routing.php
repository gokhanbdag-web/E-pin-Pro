<?php
declare(strict_types=1);
require_once __DIR__.'/supplier-sync.php';
require_once __DIR__.'/supplier-pricing.php';

function supplier_route_rank(array $rows,int $quantity,int $now): array
{
    if($quantity<1||$quantity>100)throw new InvalidArgumentException('Geçersiz adet.');
    $eligible=[];
    foreach($rows as $row){
        if((int)($row['enabled']??0)!==1||($row['last_test_status']??'')!=='success'||!supplier_quote_available($row,$now)||(int)$row['available_quantity']<$quantity)continue;
        try{
            $cost=supplier_pricing_number($row['cost'],999999999999,4);
            $rate=supplier_pricing_number($row['try_rate'],9999999999,6);
            if($cost<=0||$rate<=0)continue;
            $row['total_try']=$cost*$rate*$quantity;
            $eligible[]=$row;
        }catch(Throwable $e){continue;}
    }
    usort($eligible,fn($a,$b)=>[(int)$a['priority'],$a['total_try'],(int)$a['id']]<=>[(int)$b['priority'],$b['total_try'],(int)$b['id']]);
    return $eligible;
}

function supplier_route_candidates(PDO $pdo,int $productId,int $quantity): array
{
    $q=$pdo->prepare("SELECT m.id,m.supplier_id,s.name AS supplier_name,s.last_test_status,r.priority,r.enabled,q.cost,q.currency,q.status,q.checked_at,q.available_quantity,CASE WHEN q.currency='TRY' THEN '1' ELSE f.try_rate END AS try_rate FROM supplier_products m JOIN suppliers s ON s.id=m.supplier_id JOIN supplier_routing_rules r ON r.supplier_product_id=m.id JOIN supplier_quotes q ON q.supplier_product_id=m.id LEFT JOIN supplier_fx_rates f ON f.currency=q.currency AND f.updated_at BETWEEN UTC_TIMESTAMP()-INTERVAL 24 HOUR AND UTC_TIMESTAMP() LEFT JOIN supplier_variant_links vl ON vl.supplier_product_id=m.id WHERE vl.supplier_product_id IS NULL AND m.product_id=? AND s.status='enabled'");
    $q->execute([$productId]);
    return supplier_route_rank($q->fetchAll(PDO::FETCH_ASSOC),$quantity,time());
}

/** Unknown or pending purchases must never trigger another provider purchase. */
function supplier_route_can_switch(string $status): bool
{
    return $status==='rejected';
}
