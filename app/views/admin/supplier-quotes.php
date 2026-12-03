<h1>Tedarikçi fiyat ve stok kayıtları</h1>
<p><a href="<?= e(url('admin?section=suppliers')) ?>">Tedarikçilere dön</a></p>
<p>Son 500 eşleştirme. Tedarikçi stoğu yerel kod stoğu değildir. 15 dakikadan eski veya başarısız kayıtlar kullanılabilir sayılmaz.</p>
<table><thead><tr><th>Ürün</th><th>Alış fiyatı</th><th>Stok</th><th>Son kontrol (UTC)</th><th>Durum</th></tr></thead><tbody>
<?php foreach($quotes as $q): ?><tr><td><?= e($q['name']) ?></td><td><?= e(($q['cost']??'—').' '.($q['currency']??'')) ?></td><td><?= (int)($q['available_quantity']??0) ?></td><td><?= e($q['checked_at']??'—') ?></td><td><?= supplier_quote_available($q,time())?'Kullanılabilir':'Kullanılamaz' ?></td></tr><?php endforeach; ?>
</tbody></table><h2>Son senkronizasyonlar</h2><table><thead><tr><th>Tarih</th><th>Durum</th><th>Güncellenen</th></tr></thead><tbody><?php foreach($runs as $run): ?><tr><td><?= e($run['created_at']) ?></td><td><?= e($run['status']) ?></td><td><?= (int)$run['updated_count'] ?></td></tr><?php endforeach; ?></tbody></table>
