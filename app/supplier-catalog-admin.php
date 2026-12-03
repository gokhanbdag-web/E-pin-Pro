<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-catalog.php';
$pdo=db();$registry=supplier_registry();$id=max(0,(int)($_GET['id']??0));
$rows=[];$loaded=false;$pagination=null;$search='';$filter='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    csrf_check();
    try{
        if(($_POST['action']??'')==='category_rule'){
            supplier_category_save($pdo,$id,(string)($_POST['external_category']??''),(int)($_POST['category']??0));
            flash('success','Kategori kuralı kaydedildi.');
            redirect(url('admin?section=supplier_catalog&id='.$id));
        }
        if(($_POST['action']??'')==='link'){
            supplier_link_product($pdo,$id,(string)($_POST['external']??''),(int)($_POST['product_id']??0),(string)config('app_key'),$registry,empty($_POST['variant_id'])?null:(int)$_POST['variant_id']);
            flash('success','Ürün eşleştirildi.');
            redirect(url('admin?section=supplier_catalog&id='.$id));
        }
        if(($_POST['action']??'')==='import'){
            $selected=$_POST['selected']??[];
            if(!is_array($selected))throw new RuntimeException('Geçersiz seçim.');
            $selected=supplier_bulk_selection($selected,(string)($_POST['bulk_ids']??''));
            [$added,$skipped]=supplier_import($pdo,$id,(int)($_POST['category']??0),$selected,(string)config('app_key'),$registry);
            flash('success',"$added ürün aktarıldı, $skipped mevcut ürün atlandı.");
            redirect(url('admin?section=supplier_catalog&id='.$id));
        }
        if(($_POST['action']??'')!=='preview')throw new RuntimeException('Geçersiz işlem.');
        [, $rows]=supplier_catalog_source($pdo,$id,(string)config('app_key'),$registry);$loaded=true;
        $search=trim((string)($_POST['search']??''));$filter=trim((string)($_POST['filter']??''));
        $pagination=supplier_catalog_page($rows,$search,$filter,(int)($_POST['page']??1));$rows=$pagination['rows'];
    }catch(Throwable $e){flash('error','Katalog işlemi başarısız. Bağlantıyı ve adaptör desteğini kontrol edin.');}
}
$categories=$pdo->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
$q=$pdo->prepare('SELECT imported_count,skipped_count,status,created_at FROM supplier_import_runs WHERE supplier_id=? ORDER BY id DESC LIMIT 30');$q->execute([$id]);$runs=$q->fetchAll();
$q=$pdo->prepare('SELECT r.external_category,c.name FROM supplier_category_rules r JOIN categories c ON c.id=r.category_id WHERE r.supplier_id=? ORDER BY r.external_category');$q->execute([$id]);$rules=$q->fetchAll();
render('admin/supplier-catalog',['title'=>'Tedarikçi kataloğu','resource'=>'suppliers','rows'=>$rows,'loaded'=>$loaded,'categories'=>$categories,'runs'=>$runs,'supplierId'=>$id,'pagination'=>$pagination,'search'=>$search,'filter'=>$filter,'rules'=>$rules]);
