<?php
declare(strict_types=1);
require_once __DIR__.'/suppliers.php';

interface SupplierQuoteAdapter extends SupplierAdapter
{
    /** Return quotes keyed by external ID, with cost, currency and quantity. */
    public function quotes(array $credentials,array $externalIds): iterable;
}

function supplier_quote_normalize(array $row): array
{
    $cost=$row['cost']??null;
    $currency=$row['currency']??null;
    $quantity=$row['quantity']??null;
    if ((!is_string($cost)&&!is_int($cost)) || !preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,4})?$/D',(string)$cost)
        || !is_string($currency) || !preg_match('/^[A-Z]{3}$/D',$currency)
        || !is_int($quantity) || $quantity<0 || $quantity>2147483647) {
        throw new InvalidArgumentException('Geçersiz tedarikçi fiyatı veya stok bilgisi.');
    }
    $parts=explode('.',(string)$cost,2);
    return ['cost'=>(ltrim($parts[0],'0')?:'0').'.'.str_pad($parts[1]??'',4,'0'),'currency'=>$currency,'quantity'=>$quantity];
}

function supplier_quote_available(array $quote,int $now,int $maxAge=900): bool
{
    $checked=strtotime(($quote['checked_at']??'').' UTC');
    return ($quote['status']??'')==='success' && (int)($quote['available_quantity']??0)>0
        && $checked!==false && $checked<=$now && $now-$checked<=$maxAge;
}

function supplier_sync(PDO $pdo,int $id,string $key,SupplierRegistry $registry): int
{
    // Serialize syncs per supplier; no external calls inside a database transaction.
    $lock=$pdo->prepare("SELECT GET_LOCK(CONCAT('epin-sync-',SHA2(CONCAT(DATABASE(),':',?),256)),0)");
    // MySQL named locks are limited to 64 characters.
    $lock=$pdo->prepare("SELECT GET_LOCK(SHA2(CONCAT(DATABASE(),':supplier-sync:',?),256),0)");
    $lock->execute([$id]);
    if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('Senkronizasyon zaten çalışıyor.');
    try {
        $q=$pdo->prepare("SELECT adapter,credentials,last_test_status FROM suppliers WHERE id=?");
        $q->execute([$id]);$source=$q->fetch(PDO::FETCH_ASSOC);
        if (!$source || $source['last_test_status']!=='success') throw new RuntimeException('Bağlantı doğrulanmadı.');
        $adapter=$registry->get($source['adapter']);
        if (!$adapter instanceof SupplierQuoteAdapter) throw new RuntimeException('Fiyat ve stok adaptörü kurulu değil.');
        $q=$pdo->prepare('SELECT id,external_id FROM supplier_products WHERE supplier_id=? ORDER BY id');
        $q->execute([$id]);$mappings=$q->fetchAll(PDO::FETCH_ASSOC);
        $quotes=[];
        foreach(array_chunk($mappings,100) as $batch){
            $ids=array_column($batch,'external_id');$allowed=array_fill_keys(array_map(fn($v)=>'id:'.$v,$ids),true);
            foreach($adapter->quotes(supplier_decrypt($source['credentials'],$key),$ids) as $external=>$raw){
                $index='id:'.$external;
                if(!isset($allowed[$index])||isset($quotes[$index]))throw new RuntimeException('Beklenmeyen ürün kimliği.');
                $quotes[$index]=supplier_quote_normalize($raw);
            }
        }
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT adapter,credentials,last_test_status FROM suppliers WHERE id=? FOR UPDATE');$q->execute([$id]);
        if($q->fetch(PDO::FETCH_ASSOC)!==$source)throw new RuntimeException('Tedarikçi ayarları değişti.');
        $old=$pdo->prepare('SELECT cost,currency FROM supplier_quotes WHERE supplier_product_id=?');
        $up=$pdo->prepare('INSERT INTO supplier_quotes(supplier_product_id,cost,currency,available_quantity,checked_at,status) VALUES(?,?,?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE cost=COALESCE(VALUES(cost),cost),currency=COALESCE(VALUES(currency),currency),available_quantity=VALUES(available_quantity),checked_at=VALUES(checked_at),status=VALUES(status)');
        $history=$pdo->prepare('INSERT INTO supplier_price_history(supplier_product_id,cost,currency) VALUES(?,?,?)');
        $count=0;$missing=0;
        foreach($mappings as $m){
            $quote=$quotes['id:'.$m['external_id']]??null;
            if(!$quote){$up->execute([$m['id'],null,null,0,'missing']);$missing++;continue;}
            $old->execute([$m['id']]);$previous=$old->fetch(PDO::FETCH_ASSOC);
            if(!$previous||$previous['cost']!==$quote['cost']||$previous['currency']!==$quote['currency'])$history->execute([$m['id'],$quote['cost'],$quote['currency']]);
            $up->execute([$m['id'],$quote['cost'],$quote['currency'],$quote['quantity'],'success']);$count++;
        }
        $pdo->prepare('INSERT INTO supplier_sync_runs(supplier_id,updated_count,status) VALUES(?,?,?)')->execute([$id,$count,$missing?'partial':'success']);
        $pdo->commit();return $count;
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        $pdo->beginTransaction();
        try{
            $pdo->prepare("UPDATE supplier_quotes q JOIN supplier_products p ON p.id=q.supplier_product_id SET q.available_quantity=0,q.status='failed',q.checked_at=UTC_TIMESTAMP() WHERE p.supplier_id=?")->execute([$id]);
            $pdo->prepare("INSERT INTO supplier_sync_runs(supplier_id,status) VALUES(?,'failed')")->execute([$id]);
            $pdo->commit();
        }catch(Throwable $ignored){if($pdo->inTransaction())$pdo->rollBack();}
        throw new RuntimeException('Senkronizasyon başarısız; tedarikçi stoğu kullanılamaz.');
    }finally{
        $q=$pdo->prepare("SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(),':supplier-sync:',?),256))");$q->execute([$id]);
    }
}
