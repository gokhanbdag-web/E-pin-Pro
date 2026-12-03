<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/supplier-pricing.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$r=['percent'=>'20','fixed_profit'=>'5','minimum_profit'=>'30','rounding_step'=>'1'];
check(supplier_pricing_calculate('100','1',$r)['price']==='130.00','Minimum profit failed');
check(supplier_pricing_calculate('10','35.25',$r)['price']==='428.00','FX and rounding failed');
$r=['percent'=>'0','fixed_profit'=>'0','minimum_profit'=>'0','rounding_step'=>'0.01'];
check(supplier_pricing_calculate('10.0001','1',$r)['price']==='10.01','Upward rounding failed');
foreach(['0','-1'] as $rate){$failed=false;try{supplier_pricing_calculate('10',$rate,$r);}catch(Throwable $e){$failed=true;}check($failed,'Invalid rate accepted');}
echo "Supplier pricing checks passed.\n";
