<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-fulfillment.php';
$pdo=db();
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 try{
  $count=supplier_enqueue_paid($pdo,(int)($_POST['order_id']??0));
  flash('success',"$count yeni tedarikçi işi kaydedildi.");
 }catch(Throwable $e){flash('error','Sipariş kuyruğa alınamadı.');}
 redirect(url('admin?section=supplier_fulfillment'));
}
$jobs=$pdo->query('SELECT j.id,j.status,j.provider_reference,j.created_at,o.order_no,oi.product_name,oi.quantity,s.name AS supplier_name FROM supplier_fulfillment_jobs j JOIN order_items oi ON oi.id=j.order_item_id JOIN orders o ON o.id=oi.order_id JOIN supplier_products m ON m.id=j.supplier_product_id JOIN suppliers s ON s.id=m.supplier_id ORDER BY j.id DESC LIMIT 100')->fetchAll();
render('admin/supplier-fulfillment',['title'=>'Tedarikçi sipariş kuyruğu','resource'=>'suppliers','jobs'=>$jobs]);
