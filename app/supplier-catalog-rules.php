<?php
declare(strict_types=1);

function supplier_category_save(PDO $pdo,int $supplierId,string $external,int $categoryId): void
{
    if($external===''||strlen($external)>190||$categoryId<1)throw new InvalidArgumentException('Geçersiz kategori.');
    $pdo->prepare('INSERT INTO supplier_category_rules(supplier_id,external_category,category_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE category_id=VALUES(category_id)')->execute([$supplierId,$external,$categoryId]);
}

function supplier_category_target(PDO $pdo,int $supplierId,string $external): int
{
    $q=$pdo->prepare('SELECT category_id FROM supplier_category_rules WHERE supplier_id=? AND external_category=? FOR UPDATE');
    $q->execute([$supplierId,$external]);$id=$q->fetchColumn();
    if(!$id)throw new RuntimeException('Kategori eşleştirmesi gerekli.');
    return (int)$id;
}

function supplier_catalog_page(array $rows,string $search,string $category,int $page): array
{
    $rows=array_values(array_filter($rows,static function(array $row)use($search,$category):bool{
        return ($category===''||$row['category']===$category)&&($search===''||stripos($row['name'],$search)!==false||stripos($row['id'],$search)!==false);
    }));
    $pages=max(1,(int)ceil(count($rows)/50));$page=max(1,min($pages,$page));
    return ['rows'=>array_slice($rows,($page-1)*50,50),'page'=>$page,'pages'=>$pages,'total'=>count($rows)];
}

/** Explicit IDs allow a bounded selection spanning multiple preview pages. */
function supplier_bulk_selection(array $selected,string $lines): array
{
    if(strlen($lines)>40000||count($selected)>200)throw new InvalidArgumentException('Seçim sınırı aşıldı.');
    foreach(preg_split('/\r\n|\r|\n/',$lines) as $line){
        if(trim($line)!=='')$selected[]=trim($line);
    }
    foreach($selected as $id)if(!is_string($id)||$id===''||strlen($id)>190)throw new InvalidArgumentException('Geçersiz ürün kimliği.');
    $selected=array_values(array_unique($selected,SORT_STRING));
    if(!$selected||count($selected)>200)throw new InvalidArgumentException('1–200 ürün seçin.');
    return $selected;
}
