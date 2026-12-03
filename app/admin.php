<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/paykwik.php';
$resource=(string)($_GET['section']??'overview');
if($resource==='supplier_routing'){require APP_ROOT.'/app/supplier-routing-admin.php';return;}
if($resource==='supplier_fulfillment'){require APP_ROOT.'/app/supplier-fulfillment-admin.php';return;}
if($resource==='supplier_pricing'){require APP_ROOT.'/app/supplier-pricing-admin.php';return;}
if($resource==='supplier_quotes'){require APP_ROOT.'/app/supplier-quotes-admin.php';return;}
if($resource==='supplier_catalog'){require APP_ROOT.'/app/supplier-catalog-admin.php';return;}
if($resource==='suppliers'){require APP_ROOT.'/app/supplier-admin.php';return;}
if($resource==='contact_messages'){require APP_ROOT.'/app/contact-admin.php';return;}
$meta=[
'categories'=>['title'=>'Oyun kategorileri','table'=>'categories','fields'=>['parent_id'=>'Üst kategori','name'=>'Kategori adı','slug'=>'URL kısa adı','description'=>'Açıklama','sort_order'=>'Sıralama','status'=>'Durum']],
'products'=>['title'=>'Ürünler','table'=>'products','fields'=>['gallery_images'=>'Galeri görsel adresleri (satır başına bir URL)','platform'=>'Platform','region'=>'Bölge','currency'=>'Para birimi','usage_instructions'=>'Kullanım talimatları','name'=>'Ürün adı','slug'=>'URL kısa adı','category_id'=>'Kategori','short_description'=>'Kısa açıklama','description'=>'Ürün açıklaması','price'=>'Fiyat (TL)','image'=>'Görsel URL','delivery_type'=>'Teslimat türü','status'=>'Durum','sort_order'=>'Sıralama']],
'variants'=>['title'=>'Ürün varyantları','table'=>'product_variants','fields'=>['platform'=>'Platform','region'=>'Bölge','product_id'=>'Ana ürün','name'=>'Varyant adı','sku'=>'Stok kodu (SKU)','price'=>'Varyant fiyatı','status'=>'Durum','sort_order'=>'Sıralama']],
'pages'=>['title'=>'Sayfalar','table'=>'pages','fields'=>['title'=>'Sayfa başlığı','slug'=>'URL kısa adı','content'=>'Sayfa içeriği','status'=>'Durum']],
'coupons'=>['title'=>'İndirim kuponları','table'=>'coupons','fields'=>['code'=>'Kupon kodu','discount_type'=>'İndirim türü','discount_value'=>'İndirim değeri','min_order'=>'Minimum sepet tutarı','max_discount'=>'Maksimum indirim (0 = sınırsız)','usage_limit'=>'Kullanım limiti (0 = sınırsız)','starts_at'=>'Başlangıç tarihi','expires_at'=>'Bitiş tarihi','status'=>'Durum']],
'menus'=>['title'=>'Menü Yönetimi','table'=>'menus','fields'=>['title'=>'Menü başlığı','url'=>'Bağlantı','menu_type'=>'Menü türü','location'=>'Konum','sort_order'=>'Sıralama','status'=>'Durum']],
'backup'=>['title'=>'Veritabanı yedeği','table'=>'','fields'=>[]]
];
if(config('business_mode')!=='multi_vendor'&&$resource==='sellers')$resource='overview';
if(!isset($meta[$resource])&&!in_array($resource,['overview','reports','settings','slider','inventory','payments','orders','refunds','tickets','sellers','seller_payments' ,'backup','paykwik'],true))$resource='overview';
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$action=(string)($_POST['action']??'');try{
 if($resource==='paykwik'&&$action==='save_content'){
 $values=[];foreach(paykwik_content_fields() as $key=>$field){$value=trim((string)($_POST['content'][$key]??''));if($value===''||strlen($value)>16000)throw new RuntimeException('İçerik alanları boş veya çok uzun olamaz.');$values[$key]=$value;}
 if(!preg_match('~^(?:https://[^\\s]+|assets/images/[a-zA-Z0-9._-]+|uploads/[a-zA-Z0-9/_-]+\\.[a-zA-Z0-9]+)$~D',$values['image']))throw new RuntimeException('Geçerli görsel yolu girin.');
 if(!paykwik_page_faq($values['faq']))throw new RuntimeException('En az bir geçerli soru ve cevap girin.');
 $pdo=db();$pdo->beginTransaction();try{$q=$pdo->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');foreach($values as $key=>$value)$q->execute(['paykwik_page_'.$key,$value]);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}
 flash('success','Paykwik sayfa içeriği kaydedildi.');
 }
 elseif($resource==='paykwik'&&$action==='refresh_rate'){$rate=paykwik_fetch_tcmb_rate();paykwik_store_rate(db(),$rate);$updated=paykwik_refresh_product_prices(db(),$rate);flash('success','TCMB Euro satış kuru güncellendi: '.number_format((float)$rate['rate'],4,',','.').' TL. '.$updated.' ürün fiyatı yenilendi.');}
 elseif($resource==='paykwik'&&$action==='save_product'){
 $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$slug=trim((string)($_POST['slug']??''));
 $eur=filter_var($_POST['eur']??null,FILTER_VALIDATE_FLOAT);$margin=filter_var($_POST['margin_percent']??null,FILTER_VALIDATE_FLOAT);
 $status=(string)($_POST['status']??'draft');$delivery=(string)($_POST['delivery_type']??'manual');
 if($name===''||strlen($name)>150||!preg_match('/^[a-z0-9-]{1,150}$/',$slug)||$eur===false||$eur<=0||$eur>100000||$margin===false||$margin<0||$margin>500||!in_array($status,['active','draft','inactive'],true)||!in_array($delivery,['manual','automatic'],true))throw new RuntimeException('Paykwik ürün bilgileri geçersiz.');
 $rate=paykwik_latest_rate(db());if(!$rate)throw new RuntimeException('TCMB kuru bulunamadı.');
 paykwik_refresh_product_prices(db(),$rate);$price=paykwik_calculate_price($eur,(paykwik_reference_rate(db())??(float)$rate['rate']),$margin);
 $category=db()->query("SELECT id FROM categories WHERE slug='paykwik-kodlari'")->fetchColumn();if(!$category)throw new RuntimeException('Paykwik kategorisi bulunamadı.');
 $values=[$category,$name,$slug,trim((string)($_POST['short_description']??'')),trim((string)($_POST['description']??'')),$price,$delivery,$status,$eur,$margin];
 if($id){$q=db()->prepare('UPDATE products SET category_id=?,name=?,slug=?,short_description=?,description=?,price=?,delivery_type=?,status=?,paykwik_eur_amount=?,paykwik_margin_percent=? WHERE id=? AND paykwik_enabled=1');$q->execute([...$values,$id]);}
 else{db()->prepare('INSERT INTO products(category_id,name,slug,short_description,description,price,delivery_type,status,paykwik_eur_amount,paykwik_margin_percent,paykwik_enabled) VALUES(?,?,?,?,?,?,?,?,?,?,1)')->execute($values);}
 flash('success','Paykwik ürünü kaydedildi.');
 }
 elseif($resource==='paykwik'&&$action==='save_margin'){$productId=(int)($_POST['product_id']??0);$margin=filter_var($_POST['margin_percent']??null,FILTER_VALIDATE_FLOAT);if($productId<1||$margin===false||$margin<0||$margin>500)throw new RuntimeException('Ürün ve yüzde 0–500 aralığında geçerli kâr oranı girin.');$q=db()->prepare('SELECT paykwik_eur_amount FROM products WHERE id=? AND paykwik_enabled=1');$q->execute([$productId]);$eur=$q->fetchColumn();if($eur===false)throw new RuntimeException('Paykwik ürünü bulunamadı.');$rate=paykwik_latest_rate(db());if(!$rate)throw new RuntimeException('TCMB Euro kuru bulunamadı.');paykwik_refresh_product_prices(db(),$rate);$price=paykwik_calculate_price((float)$eur,(paykwik_reference_rate(db())??(float)$rate['rate']),(float)$margin);db()->prepare('UPDATE products SET paykwik_margin_percent=?,price=? WHERE id=? AND paykwik_enabled=1')->execute([number_format((float)$margin,3,'.',''),number_format($price,2,'.',''),$productId]);flash('success','Ürün kâr oranı ve satış fiyatı güncellendi.');}
 elseif($resource==='backup'&&$action==='restore'){
 require_once APP_ROOT.'/app/backup.php';
 $upload=$_FILES['backup_file']??null;
 if(!is_array($upload)||($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new RuntimeException('Lütfen geçerli bir SQL yedeği seçin.');
 $targetHost=trim((string)($_POST['target_db_host']??''));
 $targetName=trim((string)($_POST['target_db_name']??''));
 $targetUser=(string)($_POST['target_db_user']??'');
 $targetPass=(string)($_POST['target_db_pass']??'');
 if($targetHost===''||!preg_match('/^[A-Za-z0-9_.:-]{1,190}$/',$targetHost)||!preg_match('/^[A-Za-z0-9_]{1,64}$/',$targetName)||$targetUser==='')throw new RuntimeException('Hedef veritabanı bağlantı bilgilerini kontrol edin.');
 $targetPdo=new PDO('mysql:host='.$targetHost.';dbname='.$targetName.';charset=utf8mb4',$targetUser,$targetPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $count=restore_database_backup($targetPdo,(string)($upload['tmp_name']??''));
 flash('success',$count.' tablo boş veritabanına geri yüklendi.');
 redirect(url('admin?section=backup'));
}
 if($resource==='backup'&&$action==='export'){
 require_once APP_ROOT.'/app/backup.php';
 stream_database_backup(db());
}
if($resource==='sellers'&&config('business_mode')==='multi_vendor'&&$action==='review'){
 $id=(int)($_POST['id']??0);$decision=(string)($_POST['decision']??'');
 if(!in_array($decision,['approved','rejected'],true))throw new RuntimeException('Geçersiz başvuru kararı.');
 $pdo=db();$pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT user_id FROM seller_profiles WHERE id=? FOR UPDATE');$q->execute([$id]);$profile=$q->fetch();
  if(!$profile)throw new RuntimeException('Satıcı başvurusu bulunamadı.');
  $pdo->prepare('UPDATE seller_profiles SET status=? WHERE id=?')->execute([$decision,$id]);
  $role=$decision==='approved'?'seller':'customer';
  $pdo->prepare("UPDATE users SET role=? WHERE id=? AND role<>'admin'")->execute([$role,(int)$profile['user_id']]);
  $pdo->commit();flash('success',$decision==='approved'?'Satıcı başvurusu onaylandı.':'Satıcı başvurusu reddedildi.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
elseif($resource==='sellers'&&config('business_mode')==='multi_vendor'&&$action==='commission'){
 $id=(int)($_POST['id']??0);$rate=(float)($_POST['commission_rate']??-1);if($rate<0||$rate>50)throw new RuntimeException('Komisyon oranı 0 ile 50 arasında olmalı.');db()->prepare('UPDATE seller_profiles SET commission_rate=? WHERE id=?')->execute([number_format($rate,2,'.',''),$id]);flash('success','Satıcı komisyon oranı güncellendi.');
}
elseif($resource==='seller_payments'&&config('business_mode')==='multi_vendor'&&$action==='withdrawal_review'){
 $id=(int)($_POST['id']??0);$decision=(string)($_POST['decision']??'');
 $note=substr(trim((string)($_POST['admin_note']??'')),0,500);
 seller_review_withdrawal($id,$decision,(int)$_SESSION['user']['id'],$note);
 flash('success',$decision==='paid'?'Ödeme yapıldı olarak kaydedildi.':($decision==='approved'?'Ödeme talebi onaylandı.':'Ödeme talebi reddedildi.'));
}
elseif($resource==='refunds'&&$action==='review'){$id=(int)($_POST['id']??0);$decision=(string)($_POST['decision']??'');$note=substr(trim((string)($_POST['admin_note']??'')),0,1000);$pdo=db();$pdo->beginTransaction();try{refund_transition($pdo,$id,$decision,(int)$_SESSION['user']['id'],$note);$pdo->commit();flash('success',$decision==='processed'?'İade, yönetici tarafından ödeme sağlayıcısında tamamlandığı doğrulanarak kaydedildi. Otomatik sağlayıcı iadesi yapılmadı.':($decision==='approved'?'İade talebi onaylandı.':'İade talebi reddedildi.'));}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
 elseif($resource==='orders'&&$action==='retry_fulfillment'){$orderId=(int)($_POST['order_id']??0);$q=db()->prepare("SELECT COUNT(*) FROM refund_requests WHERE order_id=? AND status IN ('requested','approved')");$q->execute([$orderId]);if((int)$q->fetchColumn()>0)throw new RuntimeException('İade talebi incelemedeyken teslimat yeniden başlatılamaz.');restore_paid_order_reservations($orderId);fulfill_paid_order($orderId);seller_record_paid_order($orderId);$q=db()->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$orderId]);flash('success','Otomatik teslimat yeniden işlendi. Güncel sipariş durumu: '.(string)$q->fetchColumn());}
 elseif($resource==='orders'&&$action==='cancel_unpaid'){$orderId=(int)($_POST['order_id']??0);cancel_unpaid_order($orderId);flash('success','Ödenmemiş sipariş iptal edildi ve ayrılmış stok serbest bırakıldı.');}
 elseif($resource==='orders'&&$action==='manual_deliver'){$orderId=(int)($_POST['order_id']??0);$itemId=(int)($_POST['item_id']??0);$codes=array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)($_POST['codes']??''))),fn($v)=>$v!==''));if(!$codes)throw new RuntimeException('Teslim edilecek en az bir kod girin.');if(count($codes)!==count(array_unique($codes)))throw new RuntimeException('Aynı teslimatta mükerrer kod gönderilemez.');foreach($codes as $code)if(strlen($code)<3||strlen($code)>250)throw new RuntimeException('Kod uzunluğu 3–250 karakter arasında olmalı.');$pdo=db();$pdo->beginTransaction();try{$q=$pdo->prepare("SELECT o.payment_status,o.status,oi.id,oi.quantity,p.delivery_type FROM orders o JOIN order_items oi ON oi.order_id=o.id LEFT JOIN products p ON p.id=oi.product_id WHERE o.id=? AND oi.id=? FOR UPDATE");$q->execute([$orderId,$itemId]);$item=$q->fetch();if(!$item)throw new RuntimeException('Sipariş kalemi bulunamadı.');if(!in_array($item['status'],['processing','partially_delivered'],true))throw new RuntimeException('Bu sipariş durumunda manuel teslimat yapılamaz.');if($item['payment_status']!=='paid')throw new RuntimeException('Ödeme doğrulanmadan teslimat yapılamaz.');if(($item['delivery_type']??'manual')==='automatic')throw new RuntimeException('Otomatik ürün için manuel teslimat yapılamaz.');$q=$pdo->prepare("SELECT COUNT(*) FROM refund_requests WHERE order_id=? AND status IN ('requested','approved')");$q->execute([$orderId]);if((int)$q->fetchColumn()>0)throw new RuntimeException('İade talebi incelemedeyken yeni kod teslim edilemez.');$q=$pdo->prepare('SELECT COUNT(*) FROM order_deliveries WHERE order_item_id=? AND inventory_code_id IS NULL');$q->execute([$itemId]);$remaining=(int)$item['quantity']-(int)$q->fetchColumn();if($remaining<=0)throw new RuntimeException('Bu sipariş kalemi için teslim edilecek kod kalmadı.');if(count($codes)>$remaining)throw new RuntimeException('Bu kalem için en fazla '.$remaining.' kod teslim edilebilir.');$ins=$pdo->prepare('INSERT INTO order_deliveries(order_id,order_item_id,code_ciphertext,code_nonce,code_tag,admin_user_id) VALUES(?,?,?,?,?,?)');foreach($codes as $code){[$cipher,$nonce,$tag]=inventory_encrypt($code);$ins->execute([$orderId,$itemId,$cipher,$nonce,$tag,(int)$_SESSION['user']['id']]);if($ins->rowCount()!==1)throw new RuntimeException('Manuel teslimat kaydı oluşturulamadı.');}$q=$pdo->prepare("SELECT oi.id,oi.product_id,oi.variant_id,oi.quantity,COALESCE(p.delivery_type,'manual') AS delivery_type,(SELECT COUNT(*) FROM order_deliveries d WHERE d.order_item_id=oi.id AND d.inventory_code_id IS NULL) AS manual_count,(SELECT COUNT(*) FROM inventory_codes i WHERE i.product_id=oi.product_id AND ((i.variant_id IS NULL AND oi.variant_id IS NULL) OR i.variant_id=oi.variant_id) AND i.sold_order_id=o.id AND i.status='sold') AS auto_count FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?");$q->execute([$orderId]);$done=true;foreach($q->fetchAll() as $line){$delivered=$line['delivery_type']==='automatic'?(int)$line['auto_count']:(int)$line['manual_count'];if($delivered<(int)$line['quantity']){$done=false;break;}}$pdo->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$done?'delivered':'partially_delivered',$orderId]);if($done)$pdo->prepare("UPDATE seller_ledger SET status='available' WHERE order_id=? AND entry_type='sale_credit' AND status='pending'")->execute([$orderId]);$pdo->commit();flash('success',count($codes).' manuel kod teslim edildi.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}}
 elseif($resource==='tickets'&&$action==='reply'){$id=(int)($_POST['id']??0);$reply=trim((string)($_POST['admin_reply']??''));$status=(string)($_POST['status']??'open');if(!in_array($status,['open','in_progress','closed'],true))throw new RuntimeException('Geçersiz talep durumu.');if(strlen($reply)<2)throw new RuntimeException('Yanıt metni en az 2 karakter olmalı.');db()->prepare('UPDATE support_tickets SET admin_reply=?,status=? WHERE id=?')->execute([$reply,$status,$id]);flash('success','Destek talebi yanıtlandı.');}
 elseif($resource==='payments'&&$action==='save'){
 $keys=['paytr_enabled','paytr_sandbox','paytr_merchant_id','paytr_merchant_key','paytr_merchant_salt','iyzico_enabled','iyzico_sandbox','iyzico_api_key','iyzico_secret_key'];
 foreach($keys as $k){
  $v=trim((string)($_POST[$k]??''));
  if(str_ends_with($k,'enabled')||str_ends_with($k,'sandbox')) $v=isset($_POST[$k])?'1':'0';
  if(in_array($k,['paytr_merchant_key','paytr_merchant_salt','iyzico_api_key','iyzico_secret_key'],true)&&$v==='') continue;
  $st=db()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  $st->execute(['payment_'.$k,secure_setting_encrypt($v)]);
 }
 flash('success','Ödeme ayarları kaydedildi.');
}
elseif($resource==='inventory'&&$action==='import_codes'){$productId=(int)($_POST['product_id']??0);$variantId=(int)($_POST['variant_id']??0);$st=db()->prepare("SELECT id,delivery_type FROM products WHERE id=?");$st->execute([$productId]);$product=$st->fetch(PDO::FETCH_ASSOC);if(!$product)throw new RuntimeException('Ürün seçin.');if($variantId){$vst=db()->prepare("SELECT id FROM product_variants WHERE id=? AND product_id=? AND status='active'");$vst->execute([$variantId,$productId]);if(!$vst->fetch())throw new RuntimeException('Seçilen varyant bu ürüne ait değil veya yayında değil.');}$lines=preg_split('/\\r\\n|\\r|\\n/',(string)($_POST['codes']??''));$codes=[];foreach($lines as $line){$code=trim($line);if($code==='')continue;if(strlen($code)<3||strlen($code)>250)throw new RuntimeException('Kod uzunluğu 3–250 karakter arasında olmalı.');$codes[]=$code;}if(!$codes)throw new RuntimeException('En az bir kod girin.');if(count($codes)>500)throw new RuntimeException('Tek işlemde en fazla 500 kod eklenebilir.');$added=0;$duplicates=0;$pdo=db();$pdo->beginTransaction();try{$ins=$pdo->prepare("INSERT IGNORE INTO inventory_codes(product_id,variant_id,code_ciphertext,code_nonce,code_tag,code_hash,status) VALUES(?,?,?,?,?,?,'available')");foreach($codes as $code){[$cipher,$nonce,$tag,$hash]=inventory_encrypt($code);$ins->execute([$productId,$variantId?:null,$cipher,$nonce,$tag,$hash]);if($ins->rowCount()===1)$added++;else $duplicates++;}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}flash('success',$added.' kod stoğa eklendi. Tekrarlanan kod: '.$duplicates.'. Mevcut teslimat yöntemi korundu.');}
 elseif($resource==='demo'&&$action==='seed'){
 $resource='overview';$pdo=db();$pdo->beginTransaction();try{
  if(config('install_content')==='clean')throw new RuntimeException('Temiz kurulumda demo içerik ekleme kapalıdır.');
  if(config('install_content')==='demo')throw new RuntimeException('Demo katalog kurulum sırasında oluşturulur.');
  $check=$pdo->prepare("SELECT setting_value FROM settings WHERE setting_key='demo_content_seeded'");$check->execute();if($check->fetchColumn())throw new RuntimeException('Demo içerikleri daha önce eklenmiş. Mevcut içerikleriniz korunuyor.');
  $categoryData=[
   ['PC Oyunları','pc-oyunlari','Steam, PC oyunları ve dijital oyun bakiyeleri.'],
   ['PlayStation','playstation','PlayStation Store bakiyeleri ve PS Plus üyelikleri.'],
   ['Xbox','xbox','Xbox hediye kartları ve Game Pass üyelikleri.'],
   ['Mobil Oyunlar','mobil-oyunlar','Popüler mobil oyunlar için dijital bakiye ve paketler.'],
   ['Hediye Kartları','hediye-kartlari','Dijital hediye kartları ve çevrimiçi mağaza bakiyeleri.'],
   ['Yazılım & Üyelik','yazilim-uyelik','Dijital yazılım, güvenlik ve üretkenlik üyelikleri.']
  ];
  $cat=$pdo->prepare("INSERT INTO categories(name,slug,description,sort_order,status) VALUES(?,?,?,?, 'active')");$catIds=[];foreach($categoryData as $i=>$v){$cat->execute([$v[0],$v[1],$v[2],$i+1]);$catIds[$v[1]]=(int)$pdo->lastInsertId();}
  $products=[
   ['Steam Cüzdan Kodu 50 TL','steam-cuzdan-50','PC oyunlarında kullanabileceğiniz Steam bakiyesi.','Steam cüzdanınıza bakiye ekleyerek binlerce oyunu keşfedin. Dijital ürün açıklaması demo amaçlıdır.','50.00','pc-oyunlari','photo-1493711662062-fa541adb3fc8'],
   ['Steam Cüzdan Kodu 100 TL','steam-cuzdan-100','Steam hesabınız için 100 TL dijital bakiye.','Oyun, DLC ve oyun içi içerik alışverişlerinde kullanılır.','100.00','pc-oyunlari','photo-1493711662062-fa541adb3fc8'],
   ['Steam Cüzdan Kodu 250 TL','steam-cuzdan-250','Steam hesabınıza 250 TL bakiye.','Dijital cüzdan ürünü. Demo mağaza kaydıdır.','250.00','pc-oyunlari','photo-1493711662062-fa541adb3fc8'],
   ['PUBG: Battlegrounds UC Paketi','pubg-battlegrounds-uc','PUBG oyuncuları için örnek dijital ürün sayfası.','Paket içeriği ve teslimat koşulları yönetim panelinden düzenlenebilir.','149.90','pc-oyunlari','photo-1542751371-adc38448a05e'],
   ['Valorant VP 475','valorant-vp-475','Valorant VP dijital bakiye paketi.','Valorant mağazasında kullanıma yönelik örnek paket.','129.90','pc-oyunlari','photo-1542751371-adc38448a05e'],
   ['Valorant VP 1000','valorant-vp-1000','Daha büyük VP paketi.','Demo ürün; gerçek kod içermez.','249.90','pc-oyunlari','photo-1542751371-adc38448a05e'],
   ['Minecraft Java & Bedrock','minecraft-java-bedrock','Minecraft PC sürümü için dijital lisans ürün sayfası.','Platform ve bölge uyumluluğunu satın alma öncesinde kontrol edin.','699.90','pc-oyunlari','photo-1603481546238-487240415921'],
   ['EA SPORTS FC Points','ea-sports-fc-points','EA SPORTS FC için örnek puan paketi.','Dijital içerik ürünü; demo kayıt.','199.90','pc-oyunlari','photo-1511512578047-dfb367046420'],
   ['PlayStation Store 250 TL','ps-store-250','PlayStation Store cüzdan bakiyesi.','PSN hesabınızın bölgesi ile uyumlu ürün seçmeniz gerekir.','250.00','playstation','photo-1493711662062-fa541adb3fc8'],
   ['PlayStation Store 500 TL','ps-store-500','PlayStation Store için 500 TL bakiye.','Demo ürün sayfası; gerçek kod teslim edilmez.','500.00','playstation','photo-1535223289827-42f1e9919769'],
   ['PlayStation Plus Essential 3 Ay','ps-plus-essential-3','Çevrimiçi çok oyunculu deneyim ve aylık oyunlar.','Üyelik bölge koşulları satın alma öncesinde kontrol edilmelidir.','499.90','playstation','photo-1605901309584-818e25960a8f'],
   ['PlayStation Plus Extra 12 Ay','ps-plus-extra-12','Geniş oyun kataloğu için örnek üyelik paketi.','Demo ürün; gerçek abonelik başlatılmaz.','2499.90','playstation','photo-1605901309584-818e25960a8f'],
   ['PS5 Dijital Oyun Hediye Kartı','ps5-digital-gift','PlayStation oyuncuları için hediye seçeneği.','Hediye kartı ürün sayfası örneği.','349.90','playstation','photo-1486572788966-cfd3df1f5b42'],
   ['Xbox Game Pass Ultimate 1 Ay','xbox-game-pass-1','Xbox ve PC oyun kataloğu üyeliği.','Üyelik avantajları ve bölge uyumluluğu ürün detayında yönetilebilir.','299.90','xbox','photo-1542751371-adc38448a05e'],
   ['Xbox Game Pass Ultimate 3 Ay','xbox-game-pass-3','Üç aylık Game Pass örnek üyelik paketi.','Demo içeriktir; gerçek üyelik kodu bulunmaz.','799.90','xbox','photo-1535223289827-42f1e9919769'],
   ['Xbox Hediye Kartı 300 TL','xbox-gift-300','Xbox hesabınız için dijital bakiye.','Hesap bölgesi ile uyumlu hediye kartı seçin.','300.00','xbox','photo-1535223289827-42f1e9919769'],
   ['Xbox Hediye Kartı 500 TL','xbox-gift-500','Xbox Store bakiyesi için örnek ürün.','Demo ürün sayfası.','500.00','xbox','photo-1535223289827-42f1e9919769'],
   ['Roblox 400 Robux','roblox-400-robux','Roblox deneyiminiz için Robux paketi.','Demo mağaza ürünü; kod veya bakiye yüklemesi yapmaz.','159.90','mobil-oyunlar','photo-1511512578047-dfb367046420'],
   ['Roblox 800 Robux','roblox-800-robux','Daha fazla Robux için örnek paket.','Ürün seçenekleri ve fiyatları panelden düzenlenebilir.','299.90','mobil-oyunlar','photo-1511512578047-dfb367046420'],
   ['PUBG Mobile  UC 660','pubg-mobile-660','PUBG Mobile UC paketi örnek ürün.','Hesap ve bölge koşulları ürün detayında gösterilebilir.','189.90','mobil-oyunlar','photo-1542751371-adc38448a05e'],
   ['PUBG Mobile UC 1800','pubg-mobile-1800','PUBG Mobile için yüksek UC paketi.','Demo ürün; gerçek oyun içi bakiye yüklenmez.','499.90','mobil-oyunlar','photo-1542751371-adc38448a05e'],
   ['Mobile Legends 500 Elmas','mobile-legends-500','Mobile Legends elmas paketi örneği.','Oyun içi dijital ürün sayfası.','149.90','mobil-oyunlar','photo-1511512578047-dfb367046420'],
   ['Free Fire 1000 Elmas','free-fire-1000','Free Fire oyuncuları için örnek elmas paketi.','Demo içerik; gerçek kod teslimatı yoktur.','229.90','mobil-oyunlar','photo-1511512578047-dfb367046420'],
   ['Google Play Hediye Kartı 100 TL','google-play-100','Google Play bakiyesi için örnek kart.','Bölge ve hesap uyumluluğunu kontrol edin.','100.00','hediye-kartlari','photo-1550745165-9bc0b252726f'],
   ['Google Play Hediye Kartı 250 TL','google-play-250','Google Play Store için 250 TL bakiye.','Demo mağaza ürünü.','250.00','hediye-kartlari','photo-1550745165-9bc0b252726f'],
   ['Apple Gift Card 500 TL','apple-gift-500','Apple hesabınız için hediye kartı örneği.','Ülke/bölge uyumluluğu önemlidir.','500.00','hediye-kartlari','photo-1512499617640-c74ae3a79d37'],
   ['Spotify Premium 3 Ay','spotify-premium-3','Müzik üyeliği için örnek dijital paket.','Demo ürün sayfası; abonelik etkinleştirmez.','399.90','yazilim-uyelik','photo-1516280440614-37939bbacd81'],
   ['YouTube Premium 1 Ay','youtube-premium-1','Reklamsız video deneyimi için örnek üyelik.','Üyelik koşulları ve uygunluk detayları düzenlenebilir.','99.90','yazilim-uyelik','photo-1492619375914-88005aa9e8fb'],
   ['Microsoft 365 Personal 12 Ay','microsoft-365-personal','Ofis ve bulut depolama üyeliği örneği.','Demo ürün; gerçek lisans anahtarı içermez.','1999.90','yazilim-uyelik','photo-1498050108023-c5249f4df085'],
   ['Antivirüs Premium 1 Yıl','antivirus-premium-1','Cihazlarınızı korumak için örnek güvenlik üyeliği.','Lisans kapsamı ve cihaz sayısı admin tarafından düzenlenebilir.','599.90','yazilim-uyelik','photo-1550751827-4bd374c3f58b'],
   ['VPN Premium 12 Ay','vpn-premium-12','Gizlilik ve bağlantı güvenliği için örnek üyelik.','Demo ürün sayfası.','899.90','yazilim-uyelik','photo-1558494949-ef010cbdcc31'],
   ['Discord Nitro 1 Ay','discord-nitro-1','Discord Nitro üyelik paketi örneği.','Demo içerik; gerçek abonelik oluşturulmaz.','149.90','yazilim-uyelik','photo-1516280440614-37939bbacd81']
  ];
  $ins=$pdo->prepare("INSERT INTO products(category_id,name,slug,short_description,description,price,image,delivery_type,status,sort_order) VALUES(?,?,?,?,?,?,?,'manual','active',?)");
  $variant=$pdo->prepare("INSERT INTO product_variants(product_id,name,sku,price,status,sort_order) VALUES(?,?,?,?, 'active',?)");
  foreach($products as $i=>$p){$image='https://images.unsplash.com/'.$p[6].'?auto=format&fit=crop&w=900&q=82';$ins->execute([$catIds[$p[5]],$p[0],$p[1],$p[2],$p[3],$p[4],$image,$i+1]);$pid=(int)$pdo->lastInsertId();if($i<8||$i===10||$i===13||$i===17){$variant->execute([$pid,'Dijital teslimat','DEMO-'.strtoupper(str_replace('-','',$p[1])),(float)$p[4],1]);}}
  $pages=[
   ['Hakkımızda','hakkimizda',"LEVELUP, oyun ve dijital eğlence dünyasına ait ürünleri tek bir mağazada keşfetmeniz için hazırlanmış örnek bir dijital mağazadır.\n\nKoleksiyonumuzda PC, PlayStation, Xbox ve mobil oyun kategorileri ile hediye kartı ve dijital üyelik seçenekleri bulunur. Mağazanızın marka hikâyesini, hizmet yaklaşımını ve iletişim bilgilerini bu sayfadan düzenleyebilirsiniz."],
   ['Sıkça Sorulan Sorular','sss',"Dijital ürün nasıl satın alınır?\nÜrünü seçin, ürün detaylarını ve varsa paket seçeneklerini inceleyin. Ardından sepete ekleyerek sipariş adımlarını takip edin.\n\nKodlar nasıl teslim edilir?\nGerçek satışa başlamadan önce ürünün teslimat türünü belirleyin ve otomatik teslimat kullanacaksanız gerçek kod stoğunu yönetim panelinden ekleyin.\n\nDemo ürünler gerçek kod içeriyor mu?\nHayır. Bu içerikler yalnızca mağazanın görünümünü ve yönetim özelliklerini göstermek için hazırlanmıştır."],
   ['Teslimat ve İade','teslimat-iade',"Dijital teslimat\nDijital ürünlerin teslimat yöntemi ürün bazında belirlenir. Otomatik teslimat için geçerli ürün kodları stokta bulunmalıdır. Manuel teslimat ürünleri yönetici tarafından sipariş üzerinden teslim edilir.\n\nİade ve iptal\nİade, iptal ve cayma koşullarınızı işletmenizin ürün türlerine ve yürürlükteki mevzuata uygun şekilde yayına almadan önce düzenleyin."],
   ['İletişim','iletisim',"Destek ekibimizle müşteri hesabınızdaki destek talepleri üzerinden iletişime geçebilirsiniz.\n\nE-posta, telefon, adres ve çalışma saatlerinizi mağazanızın gerçek iletişim bilgileriyle güncelleyin. Bu demo içerikte gerçek iletişim bilgisi bulunmamaktadır."],
   ['Gizlilik Politikası','gizlilik-politikasi',"Bu sayfa örnek gizlilik politikası alanıdır. Yayına almadan önce hangi kişisel verileri topladığınızı, işleme amaçlarını, hukuki sebepleri, saklama sürelerini, alıcı gruplarını ve ilgili kişi haklarını işletmenize göre açıklayın.\n\nBu örnek metin hukuki danışmanlık değildir ve yayına hazır yasal metin olarak kullanılmamalıdır."]
  ];
  $page=$pdo->prepare("INSERT INTO pages(title,slug,content,status) VALUES(?,?,?,'active')");foreach($pages as $v)$page->execute($v);
  $menus=[['Ana sayfa','',1],['Hakkımızda','page/hakkimizda',2],['Sıkça Sorulanlar','page/sss',3],['Teslimat & İade','page/teslimat-iade',4],['İletişim','page/iletisim',5]];
  $menu=$pdo->prepare("INSERT INTO menus(title,url,location,sort_order,status) VALUES(?,?,'header',?,'active')");foreach($menus as $v)$menu->execute($v);$footerMenus=[['Gizlilik Politikası','page/gizlilik-politikasi',1],['Teslimat & İade','page/teslimat-iade',2]];$footerMenu=$pdo->prepare("INSERT INTO menus(title,url,location,sort_order,status) VALUES(?,?,'footer',?,'active')");foreach($footerMenus as $v)$footerMenu->execute($v);
  $coupon=$pdo->prepare("INSERT INTO coupons(code,discount_type,discount_value,min_order,max_discount,usage_limit,status) VALUES(?,?,?,?,?,0,'active')");$coupon->execute(['HOSGELDIN10','percent',10,100,150]);$coupon->execute(['OYUN50','fixed',50,300,50]);
  $defaults=['site_title'=>'LEVELUP | Dijital Oyun Mağazası','home_heading'=>'Oyun keyfin, tek tık uzağında.','home_description'=>'Steam, PlayStation, Xbox ve mobil oyunlar için dijital ürünleri keşfet. Demo mağaza içerikleri test amaçlıdır; gerçek kod veya üyelik teslim edilmez.','footer_text'=>'© '.date('Y').' LEVELUP. Demo mağaza içeriğidir.','slider_kicker'=>'OYUN DÜNYASINDAN SEÇKİLER','category_kicker'=>'PLATFORMUNU SEÇ','category_heading'=>'Favori oyun dünyanı keşfet','featured_kicker'=>'OYUNCULARIN SEÇİMİ','featured_heading'=>'Öne çıkan dijital ürünler','slider_autoplay'=>'1','slider_interval'=>'6500','demo_content_seeded'=>'1'];$setting=$pdo->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');foreach($defaults as $k=>$v)$setting->execute([$k,$v]);$setting->execute(['slider_slides_json',json_encode($demoHeroSlides,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
  $pdo->commit();flash('success','Demo mağaza hazır: 6 kategori, 32 ürün, varyantlar, 5 sayfa, menüler ve 2 kupon eklendi. Demo içerikleri gerçek dijital kod veya üyelik sağlamaz.');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
elseif($resource==='demo'&&$action==='refresh_showcase'){
 $resource='overview';
 $stmt=db()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
 $stmt->execute(['slider_slides_json',json_encode($demoHeroSlides,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
 foreach(['slider_kicker'=>'OYUN DÜNYASINDAN SEÇKİLER','slider_autoplay'=>'1','slider_interval'=>'6500','category_kicker'=>'PLATFORMUNU SEÇ','category_heading'=>'Favori oyun dünyanı keşfet','featured_kicker'=>'OYUNCULARIN SEÇİMİ','featured_heading'=>'Öne çıkan dijital ürünler'] as $key=>$value)$stmt->execute([$key,$value]);
 flash('success','Oyun görselli ana sayfa vitrini ve ŞİMDİ SATIN AL bağlantıları güncellendi.');
}

 elseif($resource==='slider'&&$action==='save'){
  $submitted=$_POST['slides']??[];if(!is_array($submitted))throw new RuntimeException('Slider verileri geçersiz.');
  $currentRaw=db()->prepare("SELECT setting_value FROM settings WHERE setting_key='slider_slides_json'");$currentRaw->execute();$current=json_decode((string)$currentRaw->fetchColumn(),true);if(!is_array($current))$current=[];
  $slides=[];$uploadDir=APP_ROOT.'/uploads/slides';
  foreach(array_slice($submitted,0,10,true) as $key=>$row){
   if(!is_array($row))continue;
   $id=(string)($row['id']??'');$old=null;foreach($current as $candidate){if(is_array($candidate)&&$id!==''&&hash_equals((string)($candidate['id']??''),$id)){$old=$candidate;break;}}
   if(!empty($row['delete']))continue;
   $title=trim((string)($row['title']??''));$description=trim((string)($row['description']??''));$image=trim((string)($row['image']??''));$link=trim((string)($row['link']??''));$button=trim((string)($row['button']??''));$sort=(int)($row['sort_order']??0);
   $file=$_FILES['slide_images']??null;$error=$file['error'][$key]??UPLOAD_ERR_NO_FILE;
   if($error!==UPLOAD_ERR_NO_FILE){
    if($error!==UPLOAD_ERR_OK)throw new RuntimeException('Slider görseli yüklenirken hata oluştu.');
    $tmp=(string)($file['tmp_name'][$key]??'');if((int)($file['size'][$key]??0)>5242880)throw new RuntimeException('Slider görseli en fazla 5 MB olabilir.');
    if(!is_uploaded_file($tmp))throw new RuntimeException('Geçersiz slider görseli.');
    $finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file($tmp);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    if(!isset($types[$mime])||!@getimagesize($tmp))throw new RuntimeException('JPG, PNG, WEBP veya GIF görseli yükleyin.');
    if(!is_dir($uploadDir)&&!mkdir($uploadDir,0755,true)&&!is_dir($uploadDir))throw new RuntimeException('Slider görsel klasörü oluşturulamadı.');
    $name=bin2hex(random_bytes(16)).'.'.$types[$mime];if(!move_uploaded_file($tmp,$uploadDir.'/'.$name))throw new RuntimeException('Slider görseli kaydedilemedi.');$image='uploads/slides/'.$name;
   }elseif($image===''&&$old){$image=(string)($old['image']??'');}
   if($title===''&&$description===''&&$image===''&&$link==='')continue;
   if($title===''||strlen($title)>180)throw new RuntimeException('Her slayta 1–180 karakterlik başlık girin.');
   if(strlen($description)>600)throw new RuntimeException('Slider açıklaması en fazla 600 karakter olabilir.');
   if($link==='')$link='#';
   if(preg_match('~^(javascript:|data:)~i',$link)||!preg_match('~^(https?://|/|#|[a-zA-Z0-9_-])~',$link))throw new RuntimeException('Slider bağlantısı geçersiz.');
   $slides[]=['id'=>$id!==''?$id:bin2hex(random_bytes(8)),'title'=>$title,'description'=>$description,'image'=>$image,'link'=>$link,'button'=>$button!==''?substr($button,0,60):'HEMEN KEŞFET','sort_order'=>$sort,'position_x'=>max(0,min(100,(int)($row['position_x']??50))),'position_y'=>max(0,min(100,(int)($row['position_y']??50))),'effect'=>in_array(($row['effect']??'fade'),['fade','zoom','slide'],true)?$row['effect']:'fade','active'=>isset($row['active'])?1:0];
  }
  usort($slides,static fn($a,$b)=>($a['sort_order']<=>$b['sort_order'])?:strcmp($a['id'],$b['id']));
  db()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['slider_slides_json',json_encode($slides,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
  flash('success','Slider vitrin kayıtları kaydedildi.');
 } elseif($resource==='settings'&&$action==='save'){
 $siteUrl=rtrim(trim((string)($_POST['site_url']??'')),'/');$parts=parse_url($siteUrl);
 if(!$parts||!isset($parts['scheme'],$parts['host'])||!in_array(strtolower($parts['scheme']),['https','http'],true)||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||filter_var($siteUrl,FILTER_VALIDATE_URL)===false)throw new RuntimeException('Geçerli Site adresini https://alanadiniz.com biçiminde girin; alt klasör kullanıyorsanız sonuna ekleyin.');
 $st=db()->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
 foreach(['site_url','site_title','home_heading','home_description','footer_text'] as $k)$st->execute([$k,$k==='site_url'?$siteUrl:trim((string)($_POST[$k]??''))]);
 $logoWidth=max(80,min(360,(int)($_POST['site_logo_width']??180)));
 $st->execute(['site_logo_width',(string)$logoWidth]);
 $currentLogo=(string)(db()->query("SELECT setting_value FROM settings WHERE setting_key='site_logo'")->fetchColumn()?:'');
 $newLogo=null;
 if(!empty($_FILES['site_logo_file'])&&($_FILES['site_logo_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  $file=$_FILES['site_logo_file'];
  if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK)throw new RuntimeException('Logo yüklenirken hata oluştu.');
  if((int)($file['size']??0)>5242880)throw new RuntimeException('Logo dosyası en fazla 5 MB olabilir.');
  if(!is_uploaded_file((string)$file['tmp_name']))throw new RuntimeException('Geçersiz logo yüklemesi.');
  $finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file((string)$file['tmp_name']);
  $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  $imageInfo=@getimagesize((string)$file['tmp_name']);
  if(!isset($types[$mime])||!$imageInfo||$imageInfo[0]>6000||$imageInfo[1]>4000)throw new RuntimeException('Logo için en fazla 6000×4000 piksel JPG, PNG veya WEBP dosyası yükleyin.');
  $uploadDir=APP_ROOT.'/uploads/branding';
  if(!is_dir($uploadDir)&&!mkdir($uploadDir,0755,true)&&!is_dir($uploadDir))throw new RuntimeException('Logo klasörü oluşturulamadı.');
  $fileName=bin2hex(random_bytes(16)).'.'.$types[$mime];
  if(!move_uploaded_file((string)$file['tmp_name'],$uploadDir.'/'.$fileName))throw new RuntimeException('Logo sunucuya kaydedilemedi.');
  $newLogo='uploads/branding/'.$fileName;
 } elseif(isset($_POST['remove_site_logo'])) {
  $newLogo='';
 }
 if($newLogo!==null)$st->execute(['site_logo',$newLogo]);
 flash('success','Mağaza ayarları kaydedildi.');

}
 elseif(isset($meta[$resource])&&$action==='save'){$m=$meta[$resource];$id=(int)($_POST['id']??0);$data=[];$uploadedImage=null;
if($resource==='products'&&$id){$type=db()->prepare('SELECT paykwik_enabled FROM products WHERE id=?');$type->execute([$id]);if((int)$type->fetchColumn()===1)throw new RuntimeException('Paykwik ürünlerini Paykwik yönetiminden düzenleyin.');}
if($resource==='products'&&!empty($_FILES['image_file'])&&($_FILES['image_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
$file=$_FILES['image_file'];if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK)throw new RuntimeException('Görsel yüklenirken hata oluştu.');
if((int)($file['size']??0)>5242880)throw new RuntimeException('Ürün görseli en fazla 5 MB olabilir.');
if(!is_uploaded_file((string)$file['tmp_name']))throw new RuntimeException('Geçersiz görsel yüklemesi.');
$finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file((string)$file['tmp_name']);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
if(!isset($types[$mime])||!@getimagesize((string)$file['tmp_name']))throw new RuntimeException('Yalnızca geçerli JPG, PNG, WEBP veya GIF görselleri yükleyebilirsiniz.');
$uploadDir=APP_ROOT.'/uploads/products';if(!is_dir($uploadDir)&&!mkdir($uploadDir,0755,true)&&!is_dir($uploadDir))throw new RuntimeException('Görsel klasörü oluşturulamadı.');
$fileName=bin2hex(random_bytes(16)).'.'.$types[$mime];if(!move_uploaded_file((string)$file['tmp_name'],$uploadDir.'/'.$fileName))throw new RuntimeException('Görsel sunucuya kaydedilemedi.');
$uploadedImage='uploads/products/'.$fileName;
}
$galleryUploads=[];if($resource==='products'&&isset($_FILES['gallery_files'])){$files=$_FILES['gallery_files'];if(!is_array($files['error']??null))throw new RuntimeException('Galeri yüklemesi geçersiz.');foreach($files['error'] as $key=>$error){if($error===UPLOAD_ERR_NO_FILE)continue;if($error!==UPLOAD_ERR_OK)throw new RuntimeException('Galeri görseli yüklenemedi.');$tmp=(string)($files['tmp_name'][$key]??'');if((int)($files['size'][$key]??0)>5242880||!is_uploaded_file($tmp))throw new RuntimeException('Galeri görseli geçersiz veya 5 MB sınırını aşıyor.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);$types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];if(!isset($types[$mime])||!@getimagesize($tmp))throw new RuntimeException('Galeri yalnızca JPG, PNG, WEBP veya GIF kabul eder.');$dir=APP_ROOT.'/uploads/products';if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new RuntimeException('Galeri klasörü oluşturulamadı.');$name=bin2hex(random_bytes(16)).'.'.$types[$mime];if(!move_uploaded_file($tmp,$dir.'/'.$name))throw new RuntimeException('Galeri dosyası kaydedilemedi.');$galleryUploads[]='uploads/products/'.$name;}}
foreach($m['fields'] as $field=>$label){$v=trim((string)($_POST[$field]??''));if($resource==='products'&&$field==='gallery_images'){ $urls=array_values(array_filter(array_map('trim',preg_split('/\\r\\n|\\r|\\n/', $v)),fn($url)=>$url!==''));$urls=array_merge($urls,$galleryUploads);if(count($urls)>8)throw new RuntimeException('Galeride en fazla 8 görsel olabilir.');foreach($urls as $imageUrl){if(strlen($imageUrl)>500||(!str_starts_with($imageUrl,'uploads/products/')&&(!filter_var($imageUrl,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($imageUrl,PHP_URL_SCHEME)),['https','http'],true))))throw new RuntimeException('Galeri görsel adresi geçersiz.');}$v=json_encode($urls,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}if($resource==='products'&&$field==='currency'){ $v=strtoupper($v);if(!in_array($v,['TRY','EUR','USD'],true))throw new RuntimeException('Desteklenmeyen para birimi.');}if(in_array($resource,['products','variants'],true)&&in_array($field,['platform','region'],true)&&strlen($v)>100)throw new RuntimeException('Platform veya bölge en fazla 100 karakter olabilir.');if($resource==='products'&&$field==='usage_instructions'&&strlen($v)>10000)throw new RuntimeException('Kullanım talimatı çok uzun.');if($resource==='products'&&$field==='paykwik_margin_percent'){if($v===''||!is_numeric($v)||(float)$v<0||(float)$v>500)throw new RuntimeException('Paykwik kâr oranı 0–500 arasında olmalı.');$v=number_format((float)$v,3,'.','');}if($resource==='products'&&$field==='paykwik_eur_amount'){if($v!==''&&(!is_numeric($v)||(float)$v<=0||(float)$v>100000))throw new RuntimeException('Paykwik Euro tutarı pozitif ve geçerli olmalı.');$v=$v===''?null:number_format((float)$v,2,'.','');}if($resource==='menus'&&$field==='menu_type'&&!in_array($v,['link','categories','cart','account','admin'],true))throw new RuntimeException('Menü türü geçersiz.');if($resource==='menus'&&$field==='url'&&in_array((string)($_POST['menu_type']??'link'),['categories','cart','account','admin'],true))$v='#';if($resource==='menus'&&$field==='location'&&!in_array($v,['header','footer'],true))throw new RuntimeException('Menü konumu geçersiz.');if($resource==='products'&&$field==='image'){if($uploadedImage!==null)$v=$uploadedImage;elseif(isset($_POST['remove_image']))$v='';elseif($v===''&&$id){$oldImage=db()->prepare('SELECT image FROM products WHERE id=?');$oldImage->execute([$id]);$v=(string)$oldImage->fetchColumn();}}if($field==='price'&&$resource==='products'&&isset($m['fields']['paykwik_eur_amount']))$v='0.00';if($field==='price'){if(!is_numeric($v)||(float)$v<0)throw new RuntimeException('Geçerli fiyat girin.');$v=number_format((float)$v,2,'.','');}if($resource==='variants'&&$field==='product_id'){if((int)$v<1)throw new RuntimeException('Varyant için ana ürün seçin.');$q=db()->prepare('SELECT id FROM products WHERE id=?');$q->execute([(int)$v]);if(!$q->fetchColumn())throw new RuntimeException('Seçilen ana ürün bulunamadı.');$v=(string)(int)$v;}if($resource==='variants'&&$field==='name'&&($v===''||strlen($v)>150))throw new RuntimeException('Varyant adı 1–150 karakter arasında olmalı.');if($resource==='variants'&&$field==='sku'){$v=strtoupper(trim($v));if($v!==''&&!preg_match('/^[A-Z0-9._-]{2,100}$/',$v))throw new RuntimeException('SKU yalnızca harf, rakam, nokta, alt çizgi ve tire içerebilir.');if($v==='')$v=null;}if($resource==='coupons'){
 if($field==='code'){$v=strtoupper(preg_replace('/\\s+/','',$v));if(!preg_match('/^[A-Z0-9_-]{3,64}$/',$v))throw new RuntimeException('Kupon kodu 3–64 karakter; harf, rakam, tire veya alt çizgi içermeli.');}
 if($field==='discount_type'&&!in_array($v,['percent','fixed'],true))throw new RuntimeException('İndirim türü geçersiz.');if($field==='discount_value'&&($_POST['discount_type']??'percent')==='percent'&&(float)$v>100)throw new RuntimeException('Yüzde indirim 100 değerini aşamaz.');
 if(in_array($field,['discount_value','min_order','max_discount'],true)){if(!is_numeric($v)||(float)$v<0)throw new RuntimeException('Kupon tutarlarını sıfır veya pozitif girin.');$v=number_format((float)$v,2,'.','');}
 if($field==='discount_value'&&(float)$v<=0)throw new RuntimeException('İndirim değeri sıfırdan büyük olmalı.');
 if($field==='usage_limit')$v=(string)max(0,(int)$v);
 if(in_array($field,['starts_at','expires_at'],true)){$v=trim(str_replace('T',' ',$v));if($v!==''){$ts=strtotime($v);if($ts===false)throw new RuntimeException('Kupon tarihi geçersiz.');$v=date('Y-m-d H:i:s',$ts);}else $v=null;}
}if($resource==='categories'&&$field==='parent_id'){ $parent=(int)$v;if($parent<0||($id&&$parent===$id))throw new RuntimeException('Geçersiz üst kategori.');if($parent){$parents=db()->query('SELECT id,parent_id FROM categories')->fetchAll(PDO::FETCH_ASSOC);$lookup=[];foreach($parents as $node)$lookup[(int)$node['id']]=(int)$node['parent_id'];if(!array_key_exists($parent,$lookup))throw new RuntimeException('Üst kategori bulunamadı.');$seen=[];$cursor=$parent;while($cursor){if($cursor===$id||isset($seen[$cursor]))throw new RuntimeException('Kategori döngüsü oluşturulamaz.');$seen[$cursor]=true;$cursor=$lookup[$cursor]??0;}}$v=$parent?:null;}if($field==='sort_order')$v=(string)(int)$v;if($field==='category_id')$v=$v===''?null:(string)(int)$v;if($field==='slug'){$ascii=function_exists('iconv')?iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$v):$v;$v=trim(preg_replace('/[^a-z0-9-]+/','-',strtolower($ascii?:$v)),'-');}if($resource==='categories'&&$field==='slug'&&($v===''||category_slug_is_reserved($v)))throw new RuntimeException('Kategori kısa adı boş olamaz ve sistem adresleriyle çakışamaz.');$data[$field]=$v;}if($resource==='products'){$data['paykwik_enabled']=0;$data['paykwik_eur_amount']=null;}if($id){$set=implode(',',array_map(fn($k)=>$k.'=?',array_keys($data)));$vals=array_values($data);$vals[]=$id;db()->prepare('UPDATE '.$m['table'].' SET '.$set.' WHERE id=?')->execute($vals);}else{$keys=array_keys($data);db()->prepare('INSERT INTO '.$m['table'].'('.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($data));}flash('success',$m['title'].' kaydedildi.');}
 elseif($resource==='products'&&$action==='bulk_status'){$ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['product_ids']??[])),fn($id)=>$id>0)));$status=(string)($_POST['bulk_status']??'');if(!$ids||count($ids)>250||!in_array($status,['active','draft','inactive'],true))throw new RuntimeException('Toplu işlem için ürünleri ve geçerli durumu seçin.');$placeholders=implode(',',array_fill(0,count($ids),'?'));db()->prepare("UPDATE products SET status=? WHERE paykwik_enabled=0 AND id IN ($placeholders)")->execute(array_merge([$status],$ids));flash('success','Seçilen ürünlerin durumları güncellendi.');}
 elseif($resource==='products'&&$action==='set_status'){
  $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'');
  if($id<1||!in_array($status,['active','draft','inactive'],true))throw new RuntimeException('Geçersiz ürün veya yayın durumu.');
  $q=db()->prepare('UPDATE products SET status=? WHERE id=? AND paykwik_enabled=0');$q->execute([$status,$id]);
  if($q->rowCount()===0){$check=db()->prepare('SELECT id FROM products WHERE id=? AND paykwik_enabled=0');$check->execute([$id]);if(!$check->fetchColumn())throw new RuntimeException('Ürün bulunamadı.');}
  flash('success','Ürün yayın durumu güncellendi.');
 }
 elseif($resource==='products'&&$action==='duplicate'){
  $id=(int)($_POST['id']??0);if($id<1)throw new RuntimeException('Kopyalanacak ürünü seçin.');
  $pdo=db();$pdo->beginTransaction();
  try{
   $q=$pdo->prepare('SELECT * FROM products WHERE id=? AND paykwik_enabled=0 FOR UPDATE');$q->execute([$id]);$original=$q->fetch(PDO::FETCH_ASSOC);
   if(!$original)throw new RuntimeException('Ürün bulunamadı.');
   unset($original['id'],$original['created_at'],$original['updated_at']);
   $original['name']=mb_substr((string)$original['name'],0,235).' (Kopya)';
   $original['slug']=rtrim(substr((string)$original['slug'],0,170),'-').'-copy-'.bin2hex(random_bytes(5));
   $original['status']='draft';
   $keys=array_keys($original);
   $pdo->prepare('INSERT INTO products ('.implode(',',$keys).') VALUES ('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($original));
   $pdo->commit();flash('success','Ürün taslak olarak çoğaltıldı.');
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 }
 elseif(isset($meta[$resource])&&$action==='delete'){$id=(int)($_POST['id']??0);if($id)db()->prepare('DELETE FROM '.$meta[$resource]['table'].' WHERE id=?'.($resource==='products'?' AND paykwik_enabled=0':''))->execute([$id]);flash('success','Kayıt silindi.');}
 else throw new RuntimeException('Geçersiz işlem.');
}catch(Throwable $e){flash('error',$e->getMessage());}redirect(url('admin?section='.$resource));}
$edit=null;$rows=[];$categories=[];$variantProducts=[];$settings=[];$stats=[];$paykwikRate=null;$paykwikProducts=[];
if($resource==='paykwik'){$paykwikRate=paykwik_latest_rate(db());if($paykwikRate)paykwik_refresh_product_prices(db(),$paykwikRate);$paykwikProducts=db()->query("SELECT * FROM products WHERE paykwik_enabled=1 ORDER BY paykwik_eur_amount")->fetchAll();}
if(isset($meta[$resource])&&$resource!=='backup'){$m=$meta[$resource];$productFilters=['q'=>trim((string)($_GET['q']??'')),'status'=>(string)($_GET['status']??''),'category_id'=>(int)($_GET['category_id']??0)];$rows=$resource==='products'?(function()use($productFilters){$where=['paykwik_enabled=0'];$params=[];if($productFilters['q']!==''){$where[]='(name LIKE ? OR slug LIKE ? OR short_description LIKE ?)';$term='%'.$productFilters['q'].'%';$params=array_merge($params,[$term,$term,$term]);}if(in_array($productFilters['status'],['active','draft','inactive'],true)){$where[]='status=?';$params[]=$productFilters['status'];}if($productFilters['category_id']>0){$where[]='category_id=?';$params[]=$productFilters['category_id'];}$sql='SELECT * FROM products'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY id DESC LIMIT 250';$st=db()->prepare($sql);$st->execute($params);return $st->fetchAll();})():($resource==='menus'?db()->query("SELECT * FROM menus ORDER BY FIELD(location,'header','footer'),sort_order,id LIMIT 250")->fetchAll():db()->query('SELECT * FROM '.$m['table'].' ORDER BY id DESC LIMIT 250')->fetchAll());if(in_array($resource,['products','categories'],true))$categories=db()->query('SELECT id,name,parent_id FROM categories ORDER BY name')->fetchAll();$variantProducts=[];if($resource==='variants'){$variantProducts=db()->query('SELECT id,name FROM products ORDER BY name')->fetchAll();$rows=db()->query('SELECT v.*,p.name AS product_name FROM product_variants v JOIN products p ON p.id=v.product_id ORDER BY v.id DESC LIMIT 250')->fetchAll();}if(isset($_GET['edit'])){$st=db()->prepare('SELECT * FROM '.$m['table'].' WHERE id=?'.($resource==='products'?' AND paykwik_enabled=0':''));$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null;}}
$sellerRows=[];if(($resource==='sellers'||$resource==='seller_payments')&&config('business_mode')==='multi_vendor'){$sellerRows=db()->query("SELECT s.*,u.name AS owner_name,u.email AS owner_email FROM seller_profiles s JOIN users u ON u.id=s.user_id ORDER BY FIELD(s.status,'pending','approved','rejected'),s.id DESC LIMIT 300")->fetchAll();}
$withdrawalRows=[];$withdrawalEvents=[];if($resource==='seller_payments'&&config('business_mode')==='multi_vendor'){$withdrawalRows=db()->query("SELECT w.*,s.shop_name,u.name AS owner_name,u.email AS owner_email FROM seller_withdrawals w JOIN seller_profiles s ON s.id=w.seller_id JOIN users u ON u.id=s.user_id ORDER BY FIELD(w.status,'pending','approved','paid','rejected'),w.id DESC LIMIT 300")->fetchAll();$eventRows=db()->query("SELECT e.*,u.name AS admin_name FROM seller_withdrawal_events e LEFT JOIN users u ON u.id=e.admin_user_id ORDER BY e.id DESC LIMIT 1000")->fetchAll();foreach($eventRows as $eventRow)$withdrawalEvents[(int)$eventRow['withdrawal_id']][]=$eventRow;}
$ticketRows=[];if($resource==='tickets'){$ticketRows=db()->query("SELECT t.*,u.name AS customer_name,u.email AS customer_email FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY t.id DESC LIMIT 300")->fetchAll();}
$refundRows=[];if($resource==='refunds'){$refundRows=db()->query("SELECT r.*,o.order_no,o.total,o.payment_status,u.name AS customer_name,u.email AS customer_email FROM refund_requests r JOIN orders o ON o.id=r.order_id JOIN users u ON u.id=r.user_id ORDER BY FIELD(r.status,'requested','approved','rejected','processed'),r.id DESC LIMIT 300")->fetchAll();}$refundEvents=[];if($resource==='refunds'){$eventRows=db()->query("SELECT e.*,u.name AS admin_name FROM refund_request_events e LEFT JOIN users u ON u.id=e.admin_user_id ORDER BY e.id DESC LIMIT 2000")->fetchAll();foreach($eventRows as $eventRow)$refundEvents[(int)$eventRow['refund_id']][]=$eventRow;}
$orderRows=[];$orderDetail=null;$orderDetailItems=[];$manualDeliveryHistory=[];$manualQueueRows=[];$manualQueueCount=0;if($resource==='orders'){$manualQueueRows=db()->query("SELECT o.id,o.order_no,o.created_at,o.status,u.name AS customer_name,u.email AS customer_email,COUNT(oi.id) AS pending_items,SUM(GREATEST(oi.quantity-COALESCE(d.delivered_count,0),0)) AS pending_codes FROM orders o JOIN users u ON u.id=o.user_id JOIN order_items oi ON oi.order_id=o.id JOIN products p ON p.id=oi.product_id AND p.delivery_type='manual' LEFT JOIN (SELECT order_item_id,COUNT(*) AS delivered_count FROM order_deliveries WHERE inventory_code_id IS NULL GROUP BY order_item_id) d ON d.order_item_id=oi.id WHERE o.payment_status='paid' AND o.status IN ('processing','partially_delivered','manual_review') AND oi.quantity>COALESCE(d.delivered_count,0) GROUP BY o.id,o.order_no,o.created_at,o.status,u.name,u.email ORDER BY o.created_at ASC,o.id ASC LIMIT 200")->fetchAll();$manualQueueCount=count($manualQueueRows);$orderRows=db()->query("SELECT o.*,u.name AS customer_name,u.email AS customer_email,(SELECT provider FROM payment_transactions pt WHERE pt.order_id=o.id ORDER BY pt.id DESC LIMIT 1) AS payment_provider FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 300")->fetchAll();if(isset($_GET['view'])){$oid=(int)$_GET['view'];$q=db()->prepare('SELECT o.*,u.name AS customer_name,u.email AS customer_email FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?');$q->execute([$oid]);$orderDetail=$q->fetch()?:null;if($orderDetail){$q=db()->prepare("SELECT oi.*,COALESCE(p.delivery_type,'manual') AS delivery_type,(SELECT COUNT(*) FROM order_deliveries d WHERE d.order_item_id=oi.id AND d.inventory_code_id IS NULL) AS delivered_count,(SELECT COUNT(*) FROM inventory_codes i WHERE i.product_id=oi.product_id AND ((i.variant_id IS NULL AND oi.variant_id IS NULL) OR i.variant_id=oi.variant_id) AND i.sold_order_id=oi.order_id AND i.status='sold') AS automatic_delivered_count FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id");$q->execute([$oid]);$orderDetailItems=$q->fetchAll();$history=$pdo??db();$hq=$history->prepare("SELECT d.id,d.order_item_id,d.created_at,d.admin_user_id,u.name AS admin_name FROM order_deliveries d LEFT JOIN users u ON u.id=d.admin_user_id WHERE d.order_id=? AND d.inventory_code_id IS NULL ORDER BY d.id DESC LIMIT 100");$hq->execute([$oid]);$manualDeliveryHistory=$hq->fetchAll();}}}
$ticketRows=[];if($resource==='tickets'){$ticketRows=db()->query("SELECT t.*,u.name AS customer_name,u.email AS customer_email FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY t.id DESC LIMIT 300")->fetchAll();}
$inventoryProducts=[];$inventoryVariants=[];$inventoryRows=[];if($resource==='inventory'){$inventoryProducts=db()->query("SELECT id,name FROM products ORDER BY name")->fetchAll();$inventoryVariants=db()->query("SELECT id,product_id,name FROM product_variants WHERE status='active' ORDER BY name")->fetchAll();$inventoryRows=db()->query("SELECT p.id,p.name,p.delivery_type,v.id AS variant_id,v.name AS variant_name,COALESCE(s.available,0) AS available,COALESCE(s.reserved,0) AS reserved,COALESCE(s.sold,0) AS sold FROM products p LEFT JOIN product_variants v ON v.product_id=p.id LEFT JOIN (SELECT product_id,variant_id,SUM(status='available') AS available,SUM(status='reserved') AS reserved,SUM(status='sold') AS sold FROM inventory_codes GROUP BY product_id,variant_id) s ON s.product_id=p.id AND s.variant_id <=> v.id UNION ALL SELECT p.id,p.name,p.delivery_type,NULL AS variant_id,NULL AS variant_name,COALESCE(s.available,0),COALESCE(s.reserved,0),COALESCE(s.sold,0) FROM products p JOIN product_variants v ON v.product_id=p.id LEFT JOIN (SELECT product_id,SUM(status='available') AS available,SUM(status='reserved') AS reserved,SUM(status='sold') AS sold FROM inventory_codes WHERE variant_id IS NULL GROUP BY product_id) s ON s.product_id=p.id WHERE v.id=(SELECT MIN(v2.id) FROM product_variants v2 WHERE v2.product_id=p.id) AND s.product_id IS NOT NULL ORDER BY name,variant_id")->fetchAll();$lowStockThreshold=5;$lowStockCount=0;$outOfStockCount=0;foreach($inventoryRows as $stockRow){if($stockRow['delivery_type']!=='automatic')continue;$available=(int)$stockRow['available'];if($available===0)$outOfStockCount++;elseif($available<=$lowStockThreshold)$lowStockCount++;}}
if(in_array($resource,['settings','payments','slider'],true))foreach(db()->query('SELECT setting_key,setting_value FROM settings')->fetchAll() as $r)$settings[$r['setting_key']]=$r['setting_value'];

$sliderSlides=[];if($resource==='slider'){$decoded=json_decode((string)($settings['slider_slides_json']??'[]'),true);if(is_array($decoded))$sliderSlides=$decoded;}
$reportRows=[];$reportSummary=['orders'=>0,'paid_orders'=>0,'revenue'=>0.0,'discounts'=>0.0];
$reportStart=(string)($_GET['start_date']??date('Y-m-d',strtotime('-29 days')));
$reportEnd=(string)($_GET['end_date']??date('Y-m-d'));
if($resource==='reports'){
 $validDate=static function(string $value):bool{return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)&&strtotime($value)!==false&&date('Y-m-d',strtotime($value))===$value;};
 if(!$validDate($reportStart)||!$validDate($reportEnd)||$reportStart>$reportEnd)throw new RuntimeException('Rapor tarih aralığı geçersiz.');
 if((strtotime($reportEnd)-strtotime($reportStart))/86400>366)throw new RuntimeException('Tek rapor aralığı en fazla 366 gün olabilir.');
 $stmt=db()->prepare("SELECT o.id,o.order_no,o.total,COALESCE(o.discount_total,0) AS discount_total,o.coupon_code,o.status,o.payment_status,o.created_at,u.name AS customer_name,u.email AS customer_email,(SELECT pt.provider FROM payment_transactions pt WHERE pt.order_id=o.id ORDER BY pt.id DESC LIMIT 1) AS payment_provider FROM orders o JOIN users u ON u.id=o.user_id WHERE o.created_at>=? AND o.created_at<DATE_ADD(?,INTERVAL 1 DAY) ORDER BY o.created_at DESC,o.id DESC");
 $stmt->execute([$reportStart,$reportEnd]);$reportRows=$stmt->fetchAll();
 foreach($reportRows as $row){$reportSummary['orders']++;$reportSummary['discounts']+=(float)$row['discount_total'];if($row['payment_status']==='paid'&&$row['status']!=='refunded'){$reportSummary['paid_orders']++;$reportSummary['revenue']+=(float)$row['total'];}}
 if(($_GET['export']??'')==='csv'){
  header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="e-pin-sales-'.$reportStart.'-'.$reportEnd.'.csv"');header('X-Content-Type-Options: nosniff');
  $out=fopen('php://output','w');fwrite($out,chr(239).chr(187).chr(191));
  fputcsv($out,['Sipariş No','Müşteri','E-posta','Toplam','İndirim','Kupon','Ödeme Durumu','Sipariş Durumu','Ödeme Sağlayıcısı','Tarih'],';');
  foreach($reportRows as $row){$safe=static function($value):string{$value=(string)$value;return preg_match('/^[=+@\- \t\r]/',$value)?"'".$value:$value;};fputcsv($out,[$safe($row['order_no']),$safe($row['customer_name']),$safe($row['customer_email']),number_format((float)$row['total'],2,'.',''),number_format((float)$row['discount_total'],2,'.',''),$safe($row['coupon_code']??''),$safe($row['payment_status']),$safe($row['status']),$safe($row['payment_provider']??''),$safe($row['created_at'])],';');}
  fclose($out);exit;
 }
}

$recentOrders=[];$revenueChart=[];$orderStatusChart=[];$bestSellingProducts=[];if($resource==='overview'){
 foreach(['Kullanıcı'=>'users','Kategori'=>'categories','Ürün'=>'products','Sipariş'=>'orders'] as $label=>$table)$stats[$label]=(int)db()->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
 $stats['Yayındaki ürün']=(int)db()->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();
 $stats['Bekleyen sipariş']=(int)db()->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','payment_failed','manual_review')")->fetchColumn();
 $stats['Onaylı ciro']=(float)db()->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status='paid' AND status<>'refunded'")->fetchColumn();
 $stats['Hazır e-pin']=(int)db()->query("SELECT COUNT(*) FROM inventory_codes WHERE status='available'")->fetchColumn();
 $q=db()->query("SELECT DATE(created_at) AS day,COALESCE(SUM(CASE WHEN payment_status='paid' AND status<>'refunded' THEN total ELSE 0 END),0) AS revenue,COUNT(*) AS orders_count FROM orders WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY day");
 $daily=[];foreach($q->fetchAll() as $r)$daily[$r['day']]=$r;
 for($i=29;$i>=0;$i--){$day=date('Y-m-d',strtotime('-'.$i.' days'));$revenueChart[]=['day'=>date('d.m',strtotime($day)),'revenue'=>(float)($daily[$day]['revenue']??0),'orders'=>(int)($daily[$day]['orders_count']??0)];}
 $q=db()->query("SELECT status,COUNT(*) AS total FROM orders GROUP BY status");$orderStatusChart=$q->fetchAll();
 $recentOrders=db()->query("SELECT o.id,o.order_no,o.total,o.status,o.payment_status,o.created_at,u.name AS customer_name FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 8")->fetchAll();
 $bestSellingProducts=db()->query("SELECT oi.product_name,SUM(oi.quantity) AS units_sold,SUM((oi.unit_price*oi.quantity)-COALESCE(oi.discount_amount,0)) AS net_sales,COUNT(DISTINCT oi.order_id) AS order_count FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.payment_status='paid' AND o.status<>'refunded' GROUP BY oi.product_id,oi.product_name ORDER BY units_sold DESC,net_sales DESC LIMIT 5")->fetchAll();
}
render('admin/manage',['title'=>$meta[$resource]['title']??($resource==='slider'?'Ana sayfa slider yönetimi':($resource==='settings'?'Mağaza ayarları':($resource==='payments'?'Ödeme ayarları':($resource==='orders'?'Siparişler':($resource==='sellers'?'Satıcı başvuruları':($resource==='seller_payments'?'Satıcı ödemeleri':($resource==='paykwik'?'Paykwik fiyat yönetimi':'Genel bakış'))))))),'resource'=>$resource,'meta'=>$meta,'paykwikRate'=>$paykwikRate,'paykwikProducts'=>$paykwikProducts,'rows'=>$rows,'edit'=>$edit,'categories'=>$categories,'settings'=>$settings,'sliderSlides'=>$sliderSlides,'stats'=>$stats,'recentOrders'=>$recentOrders,'revenueChart'=>$revenueChart,'orderStatusChart'=>$orderStatusChart,'bestSellingProducts'=>$bestSellingProducts,'reportRows'=>$reportRows,'reportSummary'=>$reportSummary,'reportStart'=>$reportStart,'reportEnd'=>$reportEnd,'inventoryProducts'=>$inventoryProducts,'inventoryVariants'=>$inventoryVariants,'variantProducts'=>$variantProducts,'inventoryRows'=>$inventoryRows,'lowStockThreshold'=>$lowStockThreshold??5,'lowStockCount'=>$lowStockCount??0,'outOfStockCount'=>$outOfStockCount??0,'sellerRows'=>$sellerRows,'paymentSettings'=>['paytr_enabled'=>payment_secret('paytr_enabled'),'paytr_sandbox'=>payment_secret('paytr_sandbox'),'paytr_merchant_id'=>payment_secret('paytr_merchant_id'),'iyzico_enabled'=>payment_secret('iyzico_enabled'),'iyzico_sandbox'=>payment_secret('iyzico_sandbox')],'ticketRows'=>$ticketRows,'withdrawalRows'=>$withdrawalRows??[],'withdrawalEvents'=>$withdrawalEvents??[],'refundRows'=>$refundRows??[],'orderDetail'=>$orderDetail??null,'manualQueueRows'=>$manualQueueRows,'manualQueueCount'=>$manualQueueCount,'manualDeliveryHistory'=>$manualDeliveryHistory,'orderDetailItems'=>$orderDetailItems??[]]);
