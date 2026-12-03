<?php
declare(strict_types=1);

interface SupplierAdapter
{
    public function testConnection(array $credentials): bool;
}

final class SupplierRegistry
{
    private array $adapters = [];

    public function register(string $key, SupplierAdapter $adapter): void
    {
        if (!preg_match('/^[a-z0-9_]{1,64}$/D', $key) || isset($this->adapters[$key])) {
            throw new InvalidArgumentException('Geçersiz veya mükerrer adaptör.');
        }
        $this->adapters[$key] = $adapter;
    }

    public function keys(): array { return array_keys($this->adapters); }

    public function get(string $key): SupplierAdapter
    {
        if (!isset($this->adapters[$key])) throw new RuntimeException('Tedarikçi adaptörü kurulu değil.');
        return $this->adapters[$key];
    }
}

function supplier_registry(): SupplierRegistry
{
    // Real adapters must be registered explicitly in code, never from user-provided URLs.
    return new SupplierRegistry();
}

function supplier_key(string $appKey): string
{
    if (strlen($appKey) < 32) throw new RuntimeException('Güvenli uygulama anahtarı gerekli.');
    return hash_hmac('sha256', 'supplier-credentials-v1', $appKey, true);
}

function supplier_encrypt(array $credentials, string $appKey): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt(json_encode($credentials, JSON_THROW_ON_ERROR), 'aes-256-gcm', supplier_key($appKey), OPENSSL_RAW_DATA, $nonce, $tag, 'supplier-v1');
    if ($cipher === false) throw new RuntimeException('Kimlik bilgileri şifrelenemedi.');
    return base64_encode($nonce . $tag . $cipher);
}

function supplier_decrypt(string $encoded, string $appKey): array
{
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Geçersiz şifreli veri.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', supplier_key($appKey), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'supplier-v1');
    if ($plain === false) throw new RuntimeException('Kimlik bilgileri çözülemedi.');
    $data = json_decode($plain, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Geçersiz kimlik bilgileri.');
    return $data;
}

function supplier_save(PDO $pdo, int $id, string $name, string $adapter, ?array $credentials, string $appKey, SupplierRegistry $registry): void
{
    if (trim($name) === '' || strlen($name) > 150 || !preg_match('/^[a-z0-9_]{1,64}$/D', $adapter)) throw new InvalidArgumentException('Tedarikçi bilgileri geçersiz.');
    if ($credentials !== null && strlen(json_encode($credentials, JSON_THROW_ON_ERROR)) > 8192) throw new InvalidArgumentException('Kimlik bilgileri çok uzun.');
    // Unregistered adapters can be prepared, but cannot be enabled or contacted.
    if ($id > 0) {
        $q = $pdo->prepare('SELECT adapter,credentials FROM suppliers WHERE id=?');
        $q->execute([$id]);
        $old = $q->fetch(PDO::FETCH_ASSOC);
        if (!$old) throw new RuntimeException('Tedarikçi bulunamadı.');
        if ($credentials === null && $old['adapter'] !== $adapter) throw new RuntimeException('Adaptör değiştiğinde yeni kimlik bilgileri girin.');
        $encrypted = $credentials === null ? $old['credentials'] : supplier_encrypt($credentials, $appKey);
        $pdo->prepare("UPDATE suppliers SET name=?,adapter=?,credentials=?,status='disabled',last_test_at=NULL,last_test_status=NULL WHERE id=?")->execute([$name,$adapter,$encrypted,$id]);
    } else {
        $pdo->prepare('INSERT INTO suppliers(name,adapter,credentials) VALUES(?,?,?)')->execute([$name,$adapter,supplier_encrypt($credentials ?? [],$appKey)]);
    }
}

function supplier_test(PDO $pdo, int $id, string $appKey, SupplierRegistry $registry): bool
{
    $q = $pdo->prepare('SELECT adapter,credentials FROM suppliers WHERE id=?');
    $q->execute([$id]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Tedarikçi bulunamadı.');
    try {
        $ok = $registry->get($row['adapter'])->testConnection(supplier_decrypt($row['credentials'], $appKey));
    } catch (Throwable $e) {
        // Never persist or expose provider exceptions: they may contain secrets.
        $ok = false;
    }
    $q = $pdo->prepare("UPDATE suppliers SET last_test_at=NOW(),last_test_status=?,status=IF(?=1,status,'disabled') WHERE id=? AND adapter=? AND credentials=?");
    $q->execute([$ok?'success':'failed',(int)$ok,$id,$row['adapter'],$row['credentials']]);
    $q=$pdo->prepare("SELECT COUNT(*) FROM suppliers WHERE id=? AND adapter=? AND credentials=? AND last_test_status='success'");
    $q->execute([$id,$row['adapter'],$row['credentials']]);
    return $ok && (int)$q->fetchColumn()===1;
}

interface SupplierBalanceAdapter extends SupplierAdapter
{
    public function balanceTry(array $credentials): string;
}

function supplier_enable(PDO $pdo,int $id,SupplierRegistry $registry): void
{
    $q=$pdo->prepare("SELECT adapter,credentials FROM suppliers WHERE id=? AND last_test_status='success' AND last_test_at>=NOW()-INTERVAL 24 HOUR");
    $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new RuntimeException('Güncel bağlantı testi gerekli.');
    $registry->get($row['adapter']);
    $q=$pdo->prepare("UPDATE suppliers SET status='enabled' WHERE id=? AND adapter=? AND credentials=? AND last_test_status='success' AND last_test_at>=NOW()-INTERVAL 24 HOUR");
    $q->execute([$id,$row['adapter'],$row['credentials']]);
}

function supplier_balance(PDO $pdo,int $id,string $key,SupplierRegistry $registry): string
{
    $q=$pdo->prepare("SELECT adapter,credentials FROM suppliers WHERE id=? AND last_test_status='success'");
    $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new RuntimeException('Bağlantı testi gerekli.');
    $adapter=$registry->get($row['adapter']);
    if(!$adapter instanceof SupplierBalanceAdapter)throw new RuntimeException('Bakiye desteği yok.');
    $balance=$adapter->balanceTry(supplier_decrypt($row['credentials'],$key));
    if(!preg_match('/^[0-9]{1,12}(?:\\.[0-9]{1,4})?$/D',$balance))throw new RuntimeException('Geçersiz bakiye.');
    return $balance;
}
