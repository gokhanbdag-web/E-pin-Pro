<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-routing.php';
$pdo=db();$candidates=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 try{
  if(($_POST['action']??'')==='preview'){
   $candidates=supplier_route_candidates($pdo,(int)($_POST['product_id']??0),(int)($_POST['quantity']??0));
  }elseif(($_POST['action']??'')==='save'){
   $id=filter_var($_POST['mapping']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   $priority=filter_var($_POST['priority']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
   if($id===false||$priority===false)throw new RuntimeException('Geçersiz kural.');
   $pdo->prepare('INSERT INTO supplier_routing_rules(supplier_product_id,priority,enabled) VALUES(?,?,?) ON DUPLICATE KEY UPDATE priority=VALUES(priority),enabled=VALUES(enabled)')->execute([$id,$priority,isset($_POST['enabled'])?1:0]);
   flash('success','Tedarik önceliği kaydedildi.');redirect(url('admin?section=supplier_routing'));
  }else throw new RuntimeException('Geçersiz işlem.');
 }catch(Throwable $e){flash('error','Tedarik kuralı işlenemedi.');}
}
$mappings=$pdo->query('SELECT m.id,m.product_id,m.external_id,p.name,s.name AS supplier_name,COALESCE(r.priority,100) AS priority,COALESCE(r.enabled,0) AS enabled FROM supplier_products m JOIN products p ON p.id=m.product_id JOIN suppliers s ON s.id=m.supplier_id LEFT JOIN supplier_routing_rules r ON r.supplier_product_id=m.id ORDER BY m.product_id,m.id LIMIT 500')->fetchAll();
render('admin/supplier-routing',['title'=>'Alternatif tedarikçiler','resource'=>'suppliers','mappings'=>$mappings,'candidates'=>$candidates]);
