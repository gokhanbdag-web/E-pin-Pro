<h1>Tedarikçi sipariş kuyruğu</h1>
<p><a href="<?= e(url('admin?section=suppliers')) ?>">Tedarikçilere dön</a></p>
<p>Bu aşamada yalnızca iş kayıtları oluşturulur. Gerçek satın alma ve kod teslimatı etkin değildir.</p>
<form method="post"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><label>Ödenmiş sipariş kimliği<input type="number" name="order_id" min="1" required></label><button>Eksik işleri kuyruğa al</button></form>
<table><thead><tr><th>Sipariş</th><th>Ürün</th><th>Adet</th><th>Tedarikçi</th><th>Durum</th><th>Tarih</th></tr></thead><tbody><?php foreach($jobs as $j): ?><tr><td><?= e($j['order_no']) ?></td><td><?= e($j['product_name']) ?></td><td><?= (int)$j['quantity'] ?></td><td><?= e($j['supplier_name']) ?></td><td><?= e($j['status']) ?></td><td><?= e($j['created_at']) ?></td></tr><?php endforeach; ?></tbody></table>
