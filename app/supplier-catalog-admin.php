<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-catalog.php';
$pdo=db();$registry=supplier_registry();$id=max(0,(int)($_GET['id']??0));
$rows=[];$loaded=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_check();
    try{
        if(($_POST['action']??'')==='link'){
            supplier_link_product($pdo,$id,(string)($_POST['external']??''),(int)($_POST['product_id']??0),(string)config('app_key'),$registry);
            flash('success','Ürün eşleştirildi.');
            redirect(url('admin?section=supplier_catalog&id='.$id));
        }
        if(($_POST['action']??'')==='import'){
            $selected=$_POST['selected']??[];
            if(!is_array($selected))throw new RuntimeException('Geçersiz seçim.');
            [$added,$skipped]=supplier_import($pdo,$id,(int)($_POST['category']??0),$selected,(string)config('app_key'),$registry);
            flash('success',"$added ürün aktarıldı, $skipped mevcut ürün atlandı.");
            redirect(url('admin?section=supplier_catalog&id='.$id));
        }
        if(($_POST['action']??'')!=='preview')throw new RuntimeException('Geçersiz işlem.');
        [, $rows]=supplier_catalog_source($pdo,$id,(string)config('app_key'),$registry);$loaded=true;
    }catch(Throwable $e){flash('error','Katalog işlemi başarısız. Bağlantıyı ve adaptör desteğini kontrol edin.');}
}
$categories=$pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
$q=$pdo->prepare('SELECT imported_count,skipped_count,status,created_at FROM supplier_import_runs WHERE supplier_id=? ORDER BY id DESC LIMIT 30');$q->execute([$id]);$runs=$q->fetchAll();
render('admin/supplier-catalog',['title'=>'Tedarikçi kataloğu','resource'=>'suppliers','rows'=>$rows,'loaded'=>$loaded,'categories'=>$categories,'runs'=>$runs,'supplierId'=>$id]);
