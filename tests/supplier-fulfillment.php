<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/supplier-fulfillment.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
check(supplier_purchase_action('pending')==='purchase','Initial action');
foreach(['submitting','unknown','provider_pending'] as $s)check(supplier_purchase_action($s)==='lookup','Unsafe retry');
foreach(['completed','rejected'] as $s)check(supplier_purchase_action($s)==='none','Terminal action');
check(supplier_purchase_result(['status'=>'completed','codes'=>['A','B']],2)['codes']===['A','B'],'Valid result rejected');
foreach([['status'=>'completed','codes'=>['A','A']],['status'=>'completed','codes'=>['A']],['status'=>'pending','codes'=>['A','B']]] as $bad){$failed=false;try{supplier_purchase_result($bad,2);}catch(Throwable $e){$failed=true;}check($failed,'Invalid result accepted');}
echo "Supplier fulfillment contract passed.\n";
