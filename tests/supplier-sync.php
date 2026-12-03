<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/supplier-sync.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
check(supplier_quote_normalize(['cost'=>'001.2','currency'=>'TRY','quantity'=>3])===['cost'=>'1.2000','currency'=>'TRY','quantity'=>3],'Decimal normalization failed');
foreach([['cost'=>'-1','currency'=>'TRY','quantity'=>1],['cost'=>'1','currency'=>'TRY','quantity'=>-1],['cost'=>'1.00001','currency'=>'TRY','quantity'=>1]] as $bad){$failed=false;try{supplier_quote_normalize($bad);}catch(InvalidArgumentException $e){$failed=true;}check($failed,'Invalid quote accepted');}
$now=time();$q=['status'=>'success','available_quantity'=>1,'checked_at'=>gmdate('Y-m-d H:i:s',$now)];
check(supplier_quote_available($q,$now),'Fresh quote rejected');
check(!supplier_quote_available($q,$now+901),'Stale quote accepted');
check(!supplier_quote_available(array_replace($q,['status'=>'failed']),$now),'Failed quote accepted');
check(!supplier_quote_available(array_replace($q,['available_quantity'=>0]),$now),'Zero stock accepted');
echo "Supplier quote checks passed.\n";
