<h1>Tedarikçi API entegrasyonları</h1>
<p><a href="<?= e(url('admin?section=supplier_routing')) ?>">Alternatif tedarikçiler</a></p>
<p><a href="<?= e(url('admin?section=supplier_fulfillment')) ?>">Tedarikçi sipariş kuyruğu</a></p>
<p><a href="<?= e(url('admin?section=supplier_pricing')) ?>">Kâr marjı ve satış fiyatları</a></p>
<p>Kimlik bilgileri şifreli saklanır. Henüz gerçek sağlayıcı adaptörü kurulu değilse bağlantı kurulamaz ve satış yapılamaz.</p>
<p>Kurulu adaptörler: <?= e(implode(', ',$adapterKeys) ?: 'Henüz yok') ?></p>
<?php foreach(array_merge([['id'=>0,'name'=>'','adapter'=>'','status'=>'disabled','last_test_at'=>null,'last_test_status'=>null]],$suppliers) as $supplier): ?>
<section class="admin-card">
<h2><?= $supplier['id'] ? e($supplier['name']) : 'Yeni tedarikçi' ?></h2>
<?php if($supplier['id']): ?><p>Durum: <?= e($supplier['status']) ?> · Son test: <?= e($supplier['last_test_status']??'Yapılmadı') ?> <?= e($supplier['last_test_at']??'') ?></p><?php endif; ?>
<form method="post">
<input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="id" value="<?= (int)$supplier['id'] ?>">
<label>Tedarikçi adı<input name="name" required maxlength="150" value="<?= e($supplier['name']) ?>"></label>
<label>Adaptör kodu<input name="adapter" required pattern="[a-z0-9_]{1,64}" value="<?= e($supplier['adapter']) ?>"></label>
<label>API kimlik bilgileri (JSON nesnesi; boş bırakılırsa mevcut bilgiler korunur)<textarea name="credentials" autocomplete="off" maxlength="8192" placeholder='{"api_key":"..."}'></textarea></label>
<button name="action" value="save">Kaydet</button>
</form>
<?php if($supplier['id']): ?><p><a href="<?= e(url('admin?section=supplier_catalog&id='.$supplier['id'])) ?>">Ürün kataloğu ve aktarım</a> · <a href="<?= e(url('admin?section=supplier_quotes&id='.$supplier['id'])) ?>">Fiyat ve stok kayıtları</a></p><form method="post"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$supplier['id'] ?>"><button name="action" value="test">Bağlantıyı test et</button><button name="action" value="sync">Fiyat ve stok güncelle</button><button name="action" value="enable">Etkinleştir</button><button name="action" value="balance">Bakiye sorgula</button><button name="action" value="disable">Devre dışı bırak</button></form><?php endif; ?>
</section>
<?php endforeach; ?>
