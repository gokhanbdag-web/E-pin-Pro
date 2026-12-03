<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/suppliers.php';
function check(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$key=str_repeat('a',64);
$secret=['api_key'=>'secret-value'];
$encrypted=supplier_encrypt($secret,$key);
check(supplier_decrypt($encrypted,$key)===$secret,'Credential roundtrip failed');
check($encrypted!==supplier_encrypt($secret,$key),'Nonce reused');
foreach([str_repeat('b',64), 'short'] as $wrong){
    $failed=false;try{supplier_decrypt($encrypted,$wrong);}catch(Throwable $e){$failed=true;}
    check($failed,'Wrong key accepted');
}
$raw=base64_decode($encrypted);$raw[30]=chr(ord($raw[30])^1);
$failed=false;try{supplier_decrypt(base64_encode($raw),$key);}catch(Throwable $e){$failed=true;}
check($failed,'Tampering accepted');
$registry=new SupplierRegistry();
$registry->register('test',new class implements SupplierAdapter {public function testConnection(array $credentials):bool{return $credentials['api_key']==='secret-value';}});
check($registry->get('test')->testConnection($secret),'Adapter dispatch failed');
$failed=false;try{$registry->get('unknown');}catch(RuntimeException $e){$failed=true;}
check($failed,'Unknown adapter accepted');
echo "Supplier core checks passed.\n";
