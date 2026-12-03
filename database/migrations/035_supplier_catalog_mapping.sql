CREATE TABLE IF NOT EXISTS supplier_category_rules (
 supplier_id BIGINT UNSIGNED NOT NULL,
 external_category VARBINARY(190) NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(supplier_id,external_category),
 FOREIGN KEY(supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
 FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS supplier_variant_links (
 supplier_product_id BIGINT UNSIGNED PRIMARY KEY,
 variant_id BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(supplier_product_id) REFERENCES supplier_products(id) ON DELETE CASCADE,
 FOREIGN KEY(variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
