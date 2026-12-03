<?php
declare(strict_types=1);
require_login('admin');
require_once APP_ROOT.'/app/supplier-sync.php';
$pdo = db();
$registry = supplier_registry();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $id = max(0,(int)($_POST['id'] ?? 0));
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            $raw = trim((string)($_POST['credentials'] ?? ''));
            $credentials = $raw === '' ? null : json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if ($raw !== '' && (!is_array($credentials) || !str_starts_with($raw,'{'))) throw new RuntimeException('JSON nesnesi gerekli.');
            supplier_save($pdo,$id,trim((string)($_POST['name']??'')),trim((string)($_POST['adapter']??'')),$credentials,(string)config('app_key'),$registry);
            flash('success','Tedarikçi kaydedildi; bağlantı doğrulanana kadar devre dışı.');
        } elseif ($action === 'test') {
            $ok = supplier_test($pdo,$id,(string)config('app_key'),$registry);
            flash($ok?'success':'error',$ok?'Bağlantı doğrulandı.':'Bağlantı doğrulanamadı veya adaptör kurulu değil.');
        } elseif ($action === 'sync') {
            $count=supplier_sync($pdo,$id,(string)config('app_key'),$registry);
            flash('success',"$count ürünün fiyat ve stok bilgisi güncellendi.");
        } elseif ($action === 'enable') {
            supplier_enable($pdo,$id,$registry);
            flash('success','Tedarikçi etkinleştirildi.');
        } elseif ($action === 'balance') {
            $balance=supplier_balance($pdo,$id,(string)config('app_key'),$registry);
            flash('success','Tedarikçi bakiyesi: '.$balance.' TL');
        } elseif ($action === 'disable') {
            $pdo->prepare("UPDATE suppliers SET status='disabled' WHERE id=?")->execute([$id]);
            flash('success','Tedarikçi devre dışı.');
        } else { throw new RuntimeException('Geçersiz işlem.'); }
    } catch (Throwable $e) {
        flash('error','İşlem tamamlanamadı. Bilgileri ve uygulama anahtarını kontrol edin.');
    }
    redirect(url('admin?section=suppliers'));
}
$suppliers = $pdo->query('SELECT id,name,adapter,status,last_test_at,last_test_status FROM suppliers ORDER BY id DESC')->fetchAll();
render('admin/suppliers',['title'=>'Tedarikçiler','resource'=>'suppliers','suppliers'=>$suppliers,'adapterKeys'=>$registry->keys()]);
