<?php
declare(strict_types=1);
require dirname(__DIR__).'/migrator.php';
require dirname(__DIR__).'/app/supplier-catalog.php';
require dirname(__DIR__).'/app/backup.php';
$host=getenv('EPIN_TEST_DB_HOST')?:'127.0.0.1';$port=getenv('EPIN_TEST_DB_PORT')?:'3306';$user=getenv('EPIN_TEST_DB_USER')?:'root';$pass=getenv('EPIN_TEST_DB_PASS')?:'';
$dsn="mysql:host=$host;port=$port;charset=utf8mb4";
$server=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='epin_catalog_'.bin2hex(random_bytes(6));
$server->exec("CREATE DATABASE `$name`");
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
try{
 $pdo=new PDO($dsn.";dbname=$name",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $GLOBALS['app_config']=['db_name'=>$name,'install_content'=>'clean','business_mode'=>'single_vendor'];
 app_migrate($pdo);
 $key=str_repeat('a',64);$registry=new SupplierRegistry();
 $registry->register('fixture',new class implements SupplierCatalogAdapter,SupplierBalanceAdapter{
  public function testConnection(array $credentials):bool{return true;}
  public function balanceTry(array $credentials):string{return '100.00';}
  public function catalog(array $credentials):iterable{yield ['id'=>'A','name'=>'Example','category'=>'Games','description'=>'<b>Text</b>','image'=>'javascript:bad'];yield ['id'=>'a','name'=>'Other','image'=>'https://example.com/unverified.png'];}
 });
 supplier_save($pdo,0,'Fixture','fixture',['api_key'=>'test'],$key,$registry);$id=(int)$pdo->lastInsertId();
 check(supplier_test($pdo,$id,$key,$registry),'Connection test failed');
 check(supplier_test($pdo,$id,$key,$registry),'Repeated test failed');
 supplier_enable($pdo,$id,$registry);
 check($pdo->query('SELECT status FROM suppliers')->fetchColumn()==='enabled','Enable failed');
 check(supplier_balance($pdo,$id,$key,$registry)==='100.00','Balance failed');
 $pdo->exec("INSERT INTO categories(name,slug) VALUES('Games','games')");$cat=(int)$pdo->lastInsertId();
 check(supplier_import($pdo,$id,$cat,['A','a'],$key,$registry)===[2,0],'Initial import failed');
 check(supplier_import($pdo,$id,$cat,['A'],$key,$registry)===[0,1],'Duplicate import failed');
 check((int)$pdo->query("SELECT COUNT(*) FROM products WHERE status='draft' AND price=0 AND image IS NULL")->fetchColumn()===2,'Unsafe imported products');
 $failed=false;try{supplier_import($pdo,$id,$cat,['missing'],$key,$registry);}catch(RuntimeException $e){$failed=true;}
 check($failed,'Unknown product accepted');
 check((int)$pdo->query("SELECT COUNT(*) FROM supplier_import_runs WHERE status='failed'")->fetchColumn()===1,'Failure not recorded');
 $product=(int)$pdo->query('SELECT product_id FROM supplier_products ORDER BY id LIMIT 1')->fetchColumn();
 supplier_save($pdo,0,'Second fixture','fixture',[],$key,$registry);$second=(int)$pdo->lastInsertId();
 check(supplier_test($pdo,$second,$key,$registry),'Second test failed');
 supplier_link_product($pdo,$second,'A',$product,$key,$registry);
 supplier_link_product($pdo,$second,'A',$product,$key,$registry);
 check((int)$pdo->query('SELECT COUNT(*) FROM supplier_products')->fetchColumn()===3,'Link idempotency failed');
 check((int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()===2,'Link duplicated product');
 $pdo->prepare("INSERT INTO product_variants(product_id,name,status) VALUES(?,'Variant','draft')")->execute([$product]);$variant=(int)$pdo->lastInsertId();
 supplier_link_product($pdo,$second,'a',$product,$key,$registry,$variant);
 check((int)$pdo->query('SELECT variant_id FROM supplier_variant_links')->fetchColumn()===$variant,'Variant mapping failed');
 $third=0;supplier_save($pdo,0,'Third fixture','fixture',[],$key,$registry);$third=(int)$pdo->lastInsertId();
 check(supplier_test($pdo,$third,$key,$registry),'Third test failed');
 supplier_category_save($pdo,$third,'Games',$cat);
 check(supplier_import($pdo,$third,0,['A'],$key,$registry)===[1,0],'Category rule import failed');
 $page=supplier_catalog_page(array_fill(0,51,['id'=>'A','name'=>'Example','category'=>'Games']),'exam','Games',2);
 check($page['total']===51&&count($page['rows'])===1&&$page['page']===2,'Catalog pagination failed');
 check(supplier_bulk_selection(['A'],"a\nA")===['A','a'],'Bulk selection failed');
 $invalid=false;try{supplier_bulk_selection([],implode("\n",range(1,201)));}catch(InvalidArgumentException $e){$invalid=true;}
 check($invalid,'Bulk limit not enforced');
 $restoreName=$name.'_restore';
 $server->exec("CREATE DATABASE `$restoreName`");
 $file=tempnam(sys_get_temp_dir(),'epin_supplier_');
 try{
  $stream=fopen($file,'wb');
  foreach(database_backup_chunks($pdo) as $chunk)fwrite($stream,$chunk);
  fclose($stream);
  $restored=new PDO($dsn.";dbname=$restoreName",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  restore_database_backup($restored,$file);
  foreach(['suppliers','supplier_products','supplier_import_runs','supplier_quotes','supplier_sync_runs','supplier_price_history','supplier_margin_rules','supplier_fx_rates','supplier_retail_history','supplier_fulfillment_jobs','supplier_routing_rules','supplier_category_rules','supplier_variant_links'] as $table){
   check((int)$pdo->query("SELECT COUNT(*) FROM ".$table)->fetchColumn()===(int)$restored->query("SELECT COUNT(*) FROM ".$table)->fetchColumn(),'Backup count mismatch: '.$table);
  }
  $encrypted=$restored->query('SELECT credentials FROM suppliers WHERE id='.(int)$id)->fetchColumn();
  check(supplier_decrypt($encrypted,$key)===['api_key'=>'test'],'Restored credentials invalid');
  check($restored->query('SELECT HEX(external_id) FROM supplier_products ORDER BY id LIMIT 1')->fetchColumn()==='41','Binary external ID lost');
 }finally{unlink($file);$server->exec("DROP DATABASE `$restoreName`");}
 echo "Supplier catalog integration passed.\n";
}finally{$server->exec("DROP DATABASE `$name`");}
