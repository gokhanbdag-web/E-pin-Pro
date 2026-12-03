<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/supplier-routing.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$now=time();$base=['enabled'=>1,'last_test_status'=>'success','status'=>'success','checked_at'=>gmdate('Y-m-d H:i:s',$now),'available_quantity'=>5,'cost'=>'10','try_rate'=>'1','priority'=>100];
$rows=[array_merge($base,['id'=>1]),array_merge($base,['id'=>2,'cost'=>'9']),array_merge($base,['id'=>3,'priority'=>1]),array_merge($base,['id'=>4,'available_quantity'=>1]),array_merge($base,['id'=>5,'enabled'=>0]),array_merge($base,['id'=>6,'try_rate'=>null]),array_merge($base,['id'=>7,'checked_at'=>gmdate('Y-m-d H:i:s',$now-901)])];
check(array_column(supplier_route_rank($rows,2,$now),'id')===[3,2,1],'Routing order or eligibility');
foreach(['pending','unknown','submitting','completed','provider_pending'] as $s)check(!supplier_route_can_switch($s),'Unsafe fallback');
check(supplier_route_can_switch('rejected'),'Rejected fallback');
echo "Supplier routing checks passed.\n";
