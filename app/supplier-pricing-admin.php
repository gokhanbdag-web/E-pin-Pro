<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-pricing.php';
$pdo=db();$preview=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 try{
  $action=$_POST['action']??'';
  if($action==='rule'){
   $scope=(string)($_POST['scope']??'');$id=(int)($_POST['scope_id']??0);
   $tables=['product'=>'products','category'=>'categories','supplier'=>'suppliers'];
   if($scope==='global')$id=0;
   else{
    if(!isset($tables[$scope])||$id<1)throw new RuntimeException('Geçersiz kapsam.');
    $q=$pdo->prepare('SELECT id FROM '.$tables[$scope].' WHERE id=?');$q->execute([$id]);if(!$q->fetchColumn())throw new RuntimeException('Kapsam bulunamadı.');
   }
   $rule=[];foreach(['percent','fixed_profit','minimum_profit','rounding_step'] as $field)$rule[$field]=(string)($_POST[$field]??'');
   supplier_pricing_calculate('1','1',$rule);
   $pdo->prepare('INSERT INTO supplier_margin_rules(scope,scope_id,percent,fixed_profit,minimum_profit,rounding_step) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE percent=VALUES(percent),fixed_profit=VALUES(fixed_profit),minimum_profit=VALUES(minimum_profit),rounding_step=VALUES(rounding_step)')->execute([$scope,$id,$rule['percent'],$rule['fixed_profit'],$rule['minimum_profit'],$rule['rounding_step']]);
  }elseif($action==='remove'){
   $pdo->prepare('DELETE FROM supplier_margin_rules WHERE scope=? AND scope_id=?')->execute([(string)($_POST['scope']??''),(int)($_POST['scope_id']??0)]);
  }elseif($action==='fx'){
   $currency=strtoupper(trim((string)($_POST['currency']??'')));$rate=(string)($_POST['rate']??'');
   if(!preg_match('/^[A-Z]{3}$/D',$currency)||$currency==='TRY'||supplier_pricing_number($rate,9999999999,6)<=0)throw new RuntimeException('Geçersiz kur.');
   $pdo->prepare('INSERT INTO supplier_fx_rates(currency,try_rate,updated_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE try_rate=VALUES(try_rate),updated_at=VALUES(updated_at)')->execute([$currency,$rate]);
  }elseif($action==='preview'){
   $preview=supplier_pricing_preview($pdo,(int)($_POST['mapping']??0));
  }elseif($action==='apply'){
   supplier_pricing_apply($pdo,(int)($_POST['mapping']??0),(string)($_POST['expected_price']??''));
  }else throw new RuntimeException('Geçersiz işlem.');
  if($action!=='preview'){flash('success','İşlem kaydedildi.');redirect(url('admin?section=supplier_pricing'));}
 }catch(Throwable $e){flash('error','Fiyatlandırma işlemi başarısız. Kural, kur ve güncel stok bilgilerini kontrol edin.');}
}
$rules=$pdo->query('SELECT * FROM supplier_margin_rules ORDER BY scope,scope_id')->fetchAll();
$rates=$pdo->query('SELECT * FROM supplier_fx_rates ORDER BY currency')->fetchAll();
$mappings=$pdo->query('SELECT m.id,p.name,p.id AS product_id,m.supplier_id,p.category_id FROM supplier_products m JOIN products p ON p.id=m.product_id ORDER BY m.id DESC LIMIT 500')->fetchAll();
$history=$pdo->query('SELECT h.*,p.name FROM supplier_retail_history h JOIN products p ON p.id=h.product_id ORDER BY h.id DESC LIMIT 50')->fetchAll();
render('admin/supplier-pricing',['title'=>'Tedarikçi kâr yönetimi','resource'=>'suppliers','rules'=>$rules,'rates'=>$rates,'mappings'=>$mappings,'history'=>$history,'preview'=>$preview]);
