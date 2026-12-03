<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-sync.php';
$id=max(0,(int)($_GET['id']??0));$pdo=db();
$q=$pdo->prepare('SELECT p.name,m.external_id,q.cost,q.currency,q.available_quantity,q.checked_at,q.status FROM supplier_products m JOIN products p ON p.id=m.product_id LEFT JOIN supplier_quotes q ON q.supplier_product_id=m.id WHERE m.supplier_id=? ORDER BY m.id DESC LIMIT 500');
$q->execute([$id]);$quotes=$q->fetchAll();
$q=$pdo->prepare('SELECT updated_count,status,created_at FROM supplier_sync_runs WHERE supplier_id=? ORDER BY id DESC LIMIT 30');$q->execute([$id]);$runs=$q->fetchAll();
render('admin/supplier-quotes',['title'=>'Tedarikçi fiyat ve stok','resource'=>'suppliers','quotes'=>$quotes,'runs'=>$runs]);
