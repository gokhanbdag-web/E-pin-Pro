<?php
declare(strict_types=1);
require_once __DIR__.'/supplier-sync.php';

interface SupplierPurchaseAdapter extends SupplierQuoteAdapter
{
    /** Provider must enforce request-key idempotency and atomic maximum total cost. */
    public function purchase(array $credentials,string $externalId,int $quantity,string $requestKey,string $maxTotalTry): array;
    public function lookup(array $credentials,string $requestKey): array;
    public function balanceTry(array $credentials): string;
}

function supplier_purchase_result(array $result,int $quantity): array
{
    $status=$result['status']??'';
    if(!in_array($status,['pending','completed','rejected','unknown'],true))throw new RuntimeException('Geçersiz sağlayıcı durumu.');
    $reference=$result['reference']??null;
    if($reference!==null&&(!is_string($reference)||strlen($reference)>190))throw new RuntimeException('Geçersiz referans.');
    $codes=$result['codes']??[];
    if(!is_array($codes)||($status==='completed'&&count($codes)!==$quantity)||($status!=='completed'&&$codes))throw new RuntimeException('Geçersiz teslimat.');
    foreach($codes as $code)if(!is_string($code)||trim($code)===''||strlen($code)>4096)throw new RuntimeException('Geçersiz kod.');
    if(count(array_unique($codes))!==count($codes))throw new RuntimeException('Mükerrer kod.');
    return ['status'=>$status,'reference'=>$reference,'codes'=>array_values($codes)];
}

function supplier_purchase_action(string $status): string
{
    return match($status){'pending'=>'purchase','submitting','unknown','provider_pending'=>'lookup',default=>'none'};
}

/** Queue only paid, simple, single-provider items. No provider calls in payment callback. */
function supplier_enqueue_paid(PDO $pdo,int $orderId): int
{
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare("SELECT payment_status,status FROM orders WHERE id=? FOR UPDATE");$q->execute([$orderId]);$order=$q->fetch(PDO::FETCH_ASSOC);
        if(!$order||$order['payment_status']!=='paid'||!in_array($order['status'],['processing','partially_delivered','manual_review'],true))throw new RuntimeException('Sipariş uygun değil.');
        $q=$pdo->prepare("SELECT id FROM refund_requests WHERE order_id=? AND status IN ('requested','approved','processed') LIMIT 1 FOR UPDATE");$q->execute([$orderId]);if($q->fetchColumn())throw new RuntimeException('İade işlemi mevcut.');
        $q=$pdo->prepare("SELECT oi.id,MIN(m.id) AS mapping FROM order_items oi JOIN supplier_products m ON m.product_id=oi.product_id LEFT JOIN supplier_variant_links vl ON vl.supplier_product_id=m.id WHERE vl.supplier_product_id IS NULL AND oi.order_id=? AND oi.variant_id IS NULL AND oi.quantity BETWEEN 1 AND 100 GROUP BY oi.id HAVING COUNT(*)=1");$q->execute([$orderId]);
        $insert=$pdo->prepare("INSERT INTO supplier_fulfillment_jobs(order_item_id,supplier_product_id,request_key) VALUES(?,?,?) ON DUPLICATE KEY UPDATE id=id");
        $count=0;foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$insert->execute([$row['id'],$row['mapping'],bin2hex(random_bytes(32))]);$count+=$insert->rowCount()===1?1:0;}
        $pdo->commit();return $count;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
