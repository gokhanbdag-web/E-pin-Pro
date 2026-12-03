<h1>Tedarikçi kataloğu</h1>
<p><a href="<?= e(url('admin?section=suppliers')) ?>">Tedarikçilere dön</a></p>
<form method="post"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><label>Arama<input name="search" value="<?= e($search) ?>"></label><label>Tedarikçi kategorisi (tam ad)<input name="filter" value="<?= e($filter) ?>"></label><label>Sayfa<input name="page" type="number" min="1" value="<?= (int)($pagination['page']??1) ?>"></label><button name="action" value="preview">Kataloğu getir</button></form>
<?php if($loaded): ?>
<p><?= (int)$pagination['total'] ?> ürün bulundu. Sayfa <?= (int)$pagination['page'] ?>/<?= (int)$pagination['pages'] ?>. Her işlemde en fazla 200 ürün aktarılabilir. Aktarılan ürünler taslak olarak kaydedilir.</p>
<form method="post"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
<label>Hedef mağaza kategorisi<select name="category" required><option value="0">Kayıtlı kategori kurallarını kullan</option><?php foreach($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<?php if(!$categories): ?><p>Önce mağazada bir kategori oluşturun.</p><?php endif; ?>
<div style="overflow-x:auto"><table><thead><tr><th>Seç</th><th>Ürün</th><th>Tedarikçi kategorisi</th><th>Kimlik</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr><td><input type="checkbox" name="selected[]" value="<?= e($row['id']) ?>" aria-label="<?= e($row['name']) ?>"></td><td><?= e($row['name']) ?></td><td><?= e($row['category']) ?></td><td><?= e($row['id']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><button name="action" value="import">Seçili ürünleri aktar</button></form>
<?php endif; ?>
<h2>Mevcut taslak ürünle eşleştir</h2>
<form method="post" class="admin-form"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><label>Tedarikçi ürün kimliği<input name="external" maxlength="190" required></label><label>Mağaza ürün kimliği<input name="product_id" type="number" min="1" required></label><label>Varyant kimliği (isteğe bağlı)<input name="variant_id" type="number" min="1"></label><button name="action" value="link">Eşleştir</button></form>
<h2>Kategori eşleştirme kuralları</h2><form method="post"><input type="hidden" name="_token" value="<?= e(csrf_token()) ?>"><label>Tedarikçi kategori adı<input name="external_category" required maxlength="190"></label><label>Mağaza kategorisi<select name="category" required><?php foreach($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label><button name="action" value="category_rule">Kaydet</button></form>
<ul><?php foreach($rules as $rule): ?><li><?= e($rule['external_category'].' → '.$rule['name']) ?></li><?php endforeach; ?></ul>
<h2>Son aktarım işlemleri</h2><table><thead><tr><th>Tarih</th><th>Durum</th><th>Eklenen</th><th>Atlanan</th></tr></thead><tbody><?php foreach($runs as $run): ?><tr><td><?= e($run['created_at']) ?></td><td><?= e($run['status']) ?></td><td><?= (int)$run['imported_count'] ?></td><td><?= (int)$run['skipped_count'] ?></td></tr><?php endforeach; ?></tbody></table>
