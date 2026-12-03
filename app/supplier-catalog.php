<?php
declare(strict_types=1);
require_once __DIR__.'/suppliers.php';

interface SupplierCatalogAdapter extends SupplierAdapter
{
    /** Return normalized products; adapters must handle provider pagination and bounded timeouts. */
    public function catalog(array $credentials): iterable;
}

function supplier_catalog_normalize(array $row): array
{
    $id = $row['id'] ?? null;
    if (!is_string($id) && !is_int($id)) throw new InvalidArgumentException('Ürün kimliği geçersiz.');
    $id = (string)$id;
    $name = trim((string)($row['name'] ?? ''));
    $category = trim((string)($row['category'] ?? ''));
    $description = (string)($row['description'] ?? '');
    $image = (string)($row['image'] ?? '');
    if ($id === '' || strlen($id)>190 || $name==='' || strlen($name)>190 || strlen($category)>190 || strlen($description)>60000) throw new InvalidArgumentException('Ürün alanları geçersiz.');
    if ($image !== '' && (strlen($image)>500 || !filter_var($image,FILTER_VALIDATE_URL) || strtolower((string)parse_url($image,PHP_URL_SCHEME))!=='https' || parse_url($image,PHP_URL_USER)!==null)) $image='';
    return ['id'=>$id,'name'=>$name,'category'=>$category,'description'=>strip_tags($description),'image'=>$image];
}

function supplier_catalog_source(PDO $pdo,int $id,string $key,SupplierRegistry $registry): array
{
    $q=$pdo->prepare("SELECT adapter,credentials FROM suppliers WHERE id=? AND last_test_status='success'");
    $q->execute([$id]);$source=$q->fetch(PDO::FETCH_ASSOC);
    if (!$source) throw new RuntimeException('Önce bağlantı testi başarılı olmalı.');
    $adapter=$registry->get($source['adapter']);
    if (!$adapter instanceof SupplierCatalogAdapter) throw new RuntimeException('Adaptör katalog desteği sunmuyor.');
    $rows=[];
    foreach ($adapter->catalog(supplier_decrypt($source['credentials'],$key)) as $raw) {
        $row=supplier_catalog_normalize($raw);
        if(isset($rows['id:'.$row['id']]))throw new RuntimeException('Mükerrer katalog kimliği.');
        $rows['id:'.$row['id']]=$row;
        if (count($rows)>5000) throw new RuntimeException('Katalog sınırı aşıldı.');
    }
    return [$source,$rows];
}

function supplier_import(PDO $pdo,int $id,int $category,array $selected,string $key,SupplierRegistry $registry): array
{
    if (!$selected || count($selected)>200) throw new InvalidArgumentException('1–200 ürün seçin.');
    try {
        [$source,$rows]=supplier_catalog_source($pdo,$id,$key,$registry);
        $pdo->beginTransaction();
        $q=$pdo->prepare("SELECT adapter,credentials FROM suppliers WHERE id=? AND last_test_status='success' FOR UPDATE");
        $q->execute([$id]);
        if ($q->fetch(PDO::FETCH_ASSOC)!==$source) throw new RuntimeException('Tedarikçi ayarları değişti.');
        $q=$pdo->prepare('SELECT id FROM categories WHERE id=? FOR UPDATE');$q->execute([$category]);
        if (!$q->fetchColumn()) throw new RuntimeException('Kategori bulunamadı.');
        $find=$pdo->prepare('SELECT product_id FROM supplier_products WHERE supplier_id=? AND external_id=?');
        $insert=$pdo->prepare("INSERT INTO products(category_id,name,slug,description,image,price,delivery_type,status) VALUES(?,?,?,?,?,0,'automatic','draft')");
        $map=$pdo->prepare('INSERT INTO supplier_products(supplier_id,external_id,product_id,external_category) VALUES(?,?,?,?)');
        $added=0;$skipped=0;
        foreach(array_unique($selected) as $external) {
            if (!is_string($external) || !isset($rows['id:'.$external])) throw new RuntimeException('Seçilen ürün katalogda yok.');
            $row=$rows['id:'.$external];
            $find->execute([$id,$external]);
            if ($find->fetchColumn()) {$skipped++;continue;}
            $slug='supplier-'.$id.'-'.hash('sha256',$external);
            $insert->execute([$category,$row['name'],$slug,$row['description'],$row['image']?:null]);
            $map->execute([$id,$external,(int)$pdo->lastInsertId(),$row['category']]);$added++;
        }
        $pdo->prepare("INSERT INTO supplier_import_runs(supplier_id,imported_count,skipped_count,status) VALUES(?,?,?,'success')")->execute([$id,$added,$skipped]);
        $pdo->commit();
        return [$added,$skipped];
    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        try{$pdo->prepare("INSERT INTO supplier_import_runs(supplier_id,status) VALUES(?,'failed')")->execute([$id]);}catch(Throwable $ignored){}
        throw new RuntimeException('Katalog aktarımı tamamlanamadı.');
    }
}

/** Explicitly associate a verified catalog item with an existing draft product. */
function supplier_link_product(PDO $pdo,int $supplierId,string $external,int $productId,string $key,SupplierRegistry $registry): void
{
    [$source,$rows]=supplier_catalog_source($pdo,$supplierId,$key,$registry);
    if(!isset($rows['id:'.$external]))throw new RuntimeException('Katalog ürünü bulunamadı.');
    $pdo->beginTransaction();
    try{
        $q=$pdo->prepare("SELECT adapter,credentials FROM suppliers WHERE id=? AND last_test_status='success' FOR UPDATE");
        $q->execute([$supplierId]);if($q->fetch(PDO::FETCH_ASSOC)!==$source)throw new RuntimeException('Tedarikçi değişti.');
        $q=$pdo->prepare("SELECT id FROM products WHERE id=? AND status='draft' FOR UPDATE");$q->execute([$productId]);
        if(!$q->fetchColumn())throw new RuntimeException('Taslak ürün gerekli.');
        $q=$pdo->prepare('SELECT product_id FROM supplier_products WHERE supplier_id=? AND external_id=?');$q->execute([$supplierId,$external]);$existing=$q->fetchColumn();
        if($existing!==false&&(int)$existing!==$productId)throw new RuntimeException('Ürün zaten eşleştirilmiş.');
        if($existing===false)$pdo->prepare('INSERT INTO supplier_products(supplier_id,external_id,product_id,external_category) VALUES(?,?,?,?)')->execute([$supplierId,$external,$productId,$rows['id:'.$external]['category']]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
