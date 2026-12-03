<?php
declare(strict_types=1);

if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql extension is required.');
$host = getenv('EPIN_TEST_DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('EPIN_TEST_DB_PORT') ?: 3306);
$user = getenv('EPIN_TEST_DB_USER') ?: 'root';
$pass = getenv('EPIN_TEST_DB_PASS') ?: '';
$server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root = dirname(__DIR__);
require_once $root . '/migrator.php';

function test_db(PDO $server, string $name, string $mode): PDO {
    if (!preg_match('/^[a-z0-9_]+$/', $name)) throw new RuntimeException('Unsafe test database name.');
    $server->exec("DROP DATABASE IF EXISTS `{$name}`");
    $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = new PDO("mysql:host=" . (getenv('EPIN_TEST_DB_HOST') ?: '127.0.0.1') . ";port=" . (int)(getenv('EPIN_TEST_DB_PORT') ?: 3306) . ";dbname={$name};charset=utf8mb4", getenv('EPIN_TEST_DB_USER') ?: 'root', getenv('EPIN_TEST_DB_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $GLOBALS['app_config'] = ['db_name' => $name, 'business_mode' => $mode];
    return $pdo;
}
function assert_true(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function migration_count(PDO $pdo): int {
    return (int)$pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
}

function expected_migration_count(string $mode): int {
    $files = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
    sort($files, SORT_STRING);
    $expected = 0;
    foreach ($files as $file) {
        $sql = file_get_contents($file);
        if ($sql === false) throw new RuntimeException('Unable to read migration: ' . basename($file));
        if (preg_match('/^-- @mode ([a-z_]+)\\s*$/m', $sql, $match) && $match[1] !== $mode) continue;
        $expected++;
    }
    return $expected;
}
function has_table(PDO $pdo, string $table): bool {
    $q = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $q->execute([$table]); return (bool)$q->fetchColumn();
}
function has_index(PDO $pdo, string $table, string $index): bool {
    $q = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?');
    $q->execute([$table, $index]); return (bool)$q->fetchColumn();
}
function has_column(PDO $pdo, string $table, string $column): bool {
    $q = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $q->execute([$table, $column]); return (bool)$q->fetchColumn();
}

// Explicit installer modes: clean must remain empty on repeated upgrades.
foreach (['single_vendor','multi_vendor'] as $installMode) {
    $name = 'epin_content_' . $installMode;
    $clean = test_db($server, $name, $installMode);
    $GLOBALS['app_config']['install_content'] = 'clean';
    app_migrate($clean);
    foreach (['categories','products','product_variants','inventory_codes'] as $table) {
        assert_true((int)$clean->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() === 0, 'Clean install populated ' . $table);
    }
    assert_true(migration_count($clean) === expected_migration_count($installMode), 'Clean install did not record migrations.');
    $clean->exec("INSERT INTO products(name,slug) VALUES('Real product','real-product')");
    app_migrate($clean);
    assert_true((int)$clean->query('SELECT COUNT(*) FROM products')->fetchColumn() === 1, 'Clean upgrade changed catalog.');
    $server->exec("DROP DATABASE `{$name}`");
}
$demo = test_db($server, 'epin_content_demo', 'single_vendor');
$GLOBALS['app_config']['install_content'] = 'demo';
app_migrate($demo);
$demoCount = (int)$demo->query("SELECT COUNT(*) FROM products WHERE status='active' AND price>0")->fetchColumn();
assert_true($demoCount > 19, 'Demo install must include priced examples beyond Paykwik.');
assert_true((int)$demo->query('SELECT COUNT(*) FROM inventory_codes')->fetchColumn() === 0, 'Demo must not fabricate codes.');
app_migrate($demo);
assert_true((int)$demo->query("SELECT COUNT(*) FROM products WHERE status='active' AND price>0")->fetchColumn() === $demoCount, 'Demo migration duplicated products.');
$server->exec('DROP DATABASE epin_content_demo');

// Clean single-vendor install, followed by a second idempotent migration pass.
$single = test_db($server, 'epin_single_test', 'single_vendor');
app_migrate($single);
assert_true(migration_count($single) === expected_migration_count('single_vendor'), 'Single-vendor install did not apply all migrations for its selected mode.');
assert_true(has_table($single, 'products') && has_table($single, 'inventory_codes'), 'Core and extended tables are missing.');
assert_true(has_table($single, 'paykwik_exchange_rates'), 'Paykwik exchange-rate table is missing.');
assert_true(has_column($single, 'products', 'paykwik_eur_amount') && has_column($single, 'products', 'paykwik_margin_percent') && has_column($single, 'products', 'paykwik_enabled'), 'Paykwik pricing fields are missing.');
$paykwikRows=$single->query("SELECT paykwik_eur_amount,paykwik_margin_percent,price,status FROM products WHERE paykwik_enabled=1 ORDER BY paykwik_eur_amount")->fetchAll(PDO::FETCH_ASSOC);
assert_true(count($paykwikRows)===19, 'Migration must create all nineteen Paykwik denominations.');
$expectedEuro=[10.0,15.0,20.0,25.0,30.0,35.0,40.0,45.0,50.0,60.0,70.0,80.0,90.0,100.0,150.0,200.0,250.0,500.0,1000.0];
$expectedMargins=[23.092,20.679,17.662,15.851,15.248,15.334,14.494,14.443,14.041,13.438,13.007,12.684,12.432,13.136,12.231,11.326,11.869,10.421,9.878];
foreach($paykwikRows as $index=>$row){assert_true((float)$row['paykwik_eur_amount']===$expectedEuro[$index], 'Paykwik denomination order or amount is incorrect.');assert_true(abs((float)$row['paykwik_margin_percent']-$expectedMargins[$index])<0.00001, 'Paykwik margin must match the requested denomination.');assert_true($row['status']==='active', 'Paykwik products must be published.');}

assert_true(has_table($single, 'login_attempts'), 'Login rate-limit table is missing from single-vendor installs.');
assert_true(!has_table($single, 'seller_profiles'), 'Single-vendor install must not create marketplace tables.');
// Capture the selected mode's actual applied version count; later migrations may
// increase this number without changing the idempotency contract.
$singleAppliedVersions = migration_count($single);
app_migrate($single);
assert_true(migration_count($single) === $singleAppliedVersions, 'Repeated single-vendor migration changed applied versions.');
assert_true((int)$single->query('SELECT COUNT(*) FROM products WHERE paykwik_enabled=1')->fetchColumn()===19, 'Repeated migration must not duplicate Paykwik denominations.');

// Clean multi-vendor install.
$multi = test_db($server, 'epin_multi_test', 'multi_vendor');
app_migrate($multi);
assert_true(migration_count($multi) === expected_migration_count('multi_vendor'), 'Multi-vendor install did not apply all migrations for its selected mode.');
assert_true(has_table($multi, 'seller_profiles') && has_table($multi, 'seller_ledger') && has_table($multi, 'seller_withdrawals') && has_table($multi, 'seller_withdrawal_events'), 'Marketplace tables are missing.');
assert_true(has_table($multi, 'login_attempts'), 'Login rate-limit table is missing from multi-vendor installs.');
assert_true(has_column($multi, 'products', 'seller_id'), 'Marketplace product seller column is missing.');
assert_true(has_index($multi, 'seller_ledger', 'uq_seller_ledger_order_entry'), 'Marketplace ledger unique index is missing.');
assert_true(has_column($multi, 'seller_ledger', 'withdrawal_id'), 'Seller withdrawal ledger reference is missing.');
assert_true(has_index($multi, 'seller_ledger', 'uq_seller_ledger_withdrawal_entry'), 'Seller withdrawal idempotency index is missing.');
$multiAppliedVersions = migration_count($multi);
app_migrate($multi);
assert_true(migration_count($multi) === $multiAppliedVersions, 'Repeated multi-vendor migration changed applied versions.');

// Simulate a partially applied marketplace migration on a legacy single-vendor database.
// DDL before the failing unique-index step must survive and the migration must resume safely.
$partial = test_db($server, 'epin_partial_test', 'single_vendor');
app_migrate($partial);
$partial->exec("CREATE TABLE seller_profiles(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id BIGINT UNSIGNED NOT NULL UNIQUE,shop_name VARCHAR(190) NOT NULL,shop_slug VARCHAR(190) NOT NULL UNIQUE,commission_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,status VARCHAR(20) NOT NULL DEFAULT 'pending',CONSTRAINT fk_seller_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$partial->exec("CREATE TABLE seller_ledger(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,seller_id BIGINT UNSIGNED NOT NULL,order_id BIGINT UNSIGNED NULL,entry_type VARCHAR(30) NOT NULL,amount DECIMAL(12,2) NOT NULL,status VARCHAR(30) NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_ledger_seller FOREIGN KEY(seller_id) REFERENCES seller_profiles(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$partial->exec("INSERT INTO users(name,email,password_hash,role) VALUES('Test Seller','seller@example.test','x','seller')");
$userId = (int)$partial->lastInsertId();
$partial->prepare("INSERT INTO orders(user_id,order_no) VALUES(?,?)")->execute([$userId, 'TEST-ORDER-1']);
$orderId = (int)$partial->lastInsertId();
$partial->prepare('UPDATE orders SET total=10.00 WHERE id=?')->execute([$orderId]);
$partial->prepare("INSERT INTO seller_profiles(user_id,shop_name,shop_slug) VALUES(?,?,?)")->execute([$userId, 'Test Shop', 'test-shop']);
$sellerId = (int)$partial->lastInsertId();
$ledger = $partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount) VALUES(?,?,'sale_credit',10)");
$ledger->execute([$sellerId, $orderId]);
$ledger->execute([$sellerId, $orderId]);

require_once $root . '/app/bootstrap.php';
$GLOBALS['app_config'] = ['db_host' => $host, 'db_name' => 'epin_partial_test', 'db_user' => $user, 'db_pass' => $pass, 'business_mode' => 'multi_vendor'];
$failedAsExpected = false;
try { db(); } catch (RuntimeException $e) {
    $failedAsExpected = str_contains($e->getMessage(), 'mükerrer kayıtlar');
}
assert_true($failedAsExpected, 'Migration must stop safely when legacy duplicate ledger entries prevent a unique index.');
$check = $partial->prepare('SELECT 1 FROM schema_migrations WHERE version=?');
$check->execute(['003_multi_vendor.sql']);
assert_true(!$check->fetchColumn(), 'Failed marketplace migration must not be marked as applied.');
assert_true(has_column($partial, 'products', 'seller_id'), 'Earlier successful DDL should remain and be detected on retry.');
$keepId = (int)$partial->query('SELECT MIN(id) FROM seller_ledger')->fetchColumn();
$delete = $partial->prepare('DELETE FROM seller_ledger WHERE id=?');
$delete->execute([$keepId]);
db();
assert_true(migration_count($partial) === expected_migration_count('multi_vendor'), 'Marketplace migrations did not resume after the duplicate was resolved through the application bootstrap.');
assert_true(has_index($partial, 'seller_ledger', 'uq_seller_ledger_order_entry'), 'Resumed migration did not create the ledger unique index.');
db();
assert_true(migration_count($partial) === expected_migration_count('multi_vendor'), 'Repeated resumed migration through the application bootstrap is not idempotent.');
// A paid withdrawal must have a durable, unique ledger reference to its request.
$partial->prepare("INSERT INTO seller_withdrawals(seller_id,amount,note) VALUES(?,5,'test payout')")->execute([$sellerId]);
$withdrawalId=(int)$partial->lastInsertId();
$withdrawalLedger=$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,withdrawal_id,entry_type,amount,status) VALUES(?,NULL,?,'withdrawal',-5,'available')");
$withdrawalLedger->execute([$sellerId,$withdrawalId]);
$duplicateWithdrawalBlocked=false;
try{$withdrawalLedger->execute([$sellerId,$withdrawalId]);}catch(PDOException $e){$duplicateWithdrawalBlocked=true;}
assert_true($duplicateWithdrawalBlocked,'The database must reject duplicate ledger debits for the same withdrawal request.');
$withdrawalRef=$partial->prepare("SELECT withdrawal_id,amount FROM seller_ledger WHERE seller_id=? AND withdrawal_id=? AND entry_type='withdrawal'");
$withdrawalRef->execute([$sellerId,$withdrawalId]);$withdrawalEntry=$withdrawalRef->fetch(PDO::FETCH_ASSOC);
assert_true($withdrawalEntry!==false&&(int)$withdrawalEntry['withdrawal_id']===$withdrawalId&&(float)$withdrawalEntry['amount']===-5.0,'Withdrawal debit must point to the exact payout request.');
$partial->prepare("INSERT INTO seller_withdrawal_events(withdrawal_id,admin_user_id,from_status,to_status,note) VALUES(?,?,'pending','approved','review test')")->execute([$withdrawalId,$userId]);
$eventCheck=$partial->prepare('SELECT from_status,to_status,note FROM seller_withdrawal_events WHERE withdrawal_id=?');$eventCheck->execute([$withdrawalId]);$event=$eventCheck->fetch(PDO::FETCH_ASSOC);
assert_true($event!==false&&$event['from_status']==='pending'&&$event['to_status']==='approved'&&$event['note']==='review test','Withdrawal state changes must have an auditable actor-linked history.');


// Financial summary reconciles pending credits, net available ledger, reservations and historical payouts.
$beforeFinance=seller_financial_summary($sellerId);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'sale_credit',12,'pending')")->execute([$sellerId]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'sale_credit',100,'available')")->execute([$sellerId]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'refund_debit',-20,'available')")->execute([$sellerId]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'platform_commission',-5,'settled')")->execute([$sellerId]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'commission_reversal',2,'settled')")->execute([$sellerId]);
$partial->prepare("INSERT INTO seller_withdrawals(seller_id,amount,status,note) VALUES(?,15,'pending','pending summary test'),(?,5,'approved','approved summary test'),(?,30,'paid','paid summary test')")->execute([$sellerId,$sellerId,$sellerId]);
$afterFinance=seller_financial_summary($sellerId);
assert_true(abs(($afterFinance['pendingEarnings']-$beforeFinance['pendingEarnings'])-12)<0.001,'Pending seller earnings must be reported separately.');
assert_true(abs(($afterFinance['ledgerBalance']-$beforeFinance['ledgerBalance'])-80)<0.001,'Net available ledger must include refund debits but exclude settled commission rows.');
assert_true(abs(($afterFinance['reservedBalance']-$beforeFinance['reservedBalance'])-20)<0.001,'Pending and approved withdrawals must reserve funds.');
assert_true(abs(($afterFinance['withdrawnTotal']-$beforeFinance['withdrawnTotal'])-30)<0.001,'Paid withdrawals must be reported as historical payouts.');
assert_true(abs(($afterFinance['refundedTotal']-$beforeFinance['refundedTotal'])-20)<0.001,'Refund debits must be shown as positive refunded totals.');
assert_true(abs(($afterFinance['commissionNet']-$beforeFinance['commissionNet'])-(-3))<0.001,'Commission reversals must offset platform commission.');

// Withdrawal request creation serializes on the seller row and includes existing reservations.
$withdrawalCapacity=seller_financial_summary($sellerId)['availableBalance'];
assert_true($withdrawalCapacity>=1,'Test seller must have funds available for withdrawal reservation checks.');
$firstRequest=seller_request_withdrawal($sellerId,$withdrawalCapacity);
assert_true($firstRequest>0,'A valid withdrawal request should be created.');
$overspendRejected=false;
try{seller_request_withdrawal($sellerId,0.01);}catch(RuntimeException $e){$overspendRejected=str_contains($e->getMessage(),'yetersiz');}
assert_true($overspendRejected,'A second withdrawal request must not reserve funds already committed by a pending request.');
$requestedRow=$partial->prepare('SELECT amount,status FROM seller_withdrawals WHERE id=? AND seller_id=?');$requestedRow->execute([$firstRequest,$sellerId]);$requested=$requestedRow->fetch(PDO::FETCH_ASSOC);
assert_true($requested!==false&&(float)$requested['amount']===$withdrawalCapacity&&$requested['status']==='pending','A withdrawal request must persist its rounded amount in pending state.');
$creationEvent=$partial->prepare("SELECT from_status,to_status,admin_user_id,note FROM seller_withdrawal_events WHERE withdrawal_id=? ORDER BY id LIMIT 1");$creationEvent->execute([$firstRequest]);$createdAudit=$creationEvent->fetch(PDO::FETCH_ASSOC);
assert_true($createdAudit!==false&&$createdAudit['from_status']==='created'&&$createdAudit['to_status']==='pending'&&$createdAudit['admin_user_id']===null&&$createdAudit['note']===null,'Withdrawal creation must be recorded as a system audit event.');
$invalidAmountRejected=false;
try{seller_request_withdrawal($sellerId,NAN);}catch(RuntimeException $e){$invalidAmountRejected=true;}
assert_true($invalidAmountRejected,'Non-finite withdrawal amounts must be rejected.');
 
// Two independent MySQL sessions must not acquire the same seller or withdrawal row lock concurrently.
$lockProbe = new PDO(
    "mysql:host={$host};port={$port};dbname=epin_partial_test;charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$partial->beginTransaction();
$partial->prepare('SELECT id FROM seller_profiles WHERE id=? FOR UPDATE')->execute([$sellerId]);
$lockProbe->beginTransaction();
$sellerLockBlocked = false;
try {
    $lockProbe->prepare('SELECT id FROM seller_profiles WHERE id=? FOR UPDATE NOWAIT')->execute([$sellerId]);
} catch (PDOException $e) {
    $sellerLockBlocked = (int)($e->errorInfo[1] ?? 0) === 3572;
}
$lockProbe->rollBack();
assert_true($sellerLockBlocked, 'A second database session must not bypass the seller row lock used to serialize withdrawal reservations.');
$partial->commit();
$lockProbe->beginTransaction();
$lockProbe->prepare('SELECT id FROM seller_profiles WHERE id=? FOR UPDATE NOWAIT')->execute([$sellerId]);
$lockProbe->commit();

$partial->beginTransaction();
$partial->prepare('SELECT id FROM seller_withdrawals WHERE id=? FOR UPDATE')->execute([$firstRequest]);
$lockProbe->beginTransaction();
$withdrawalLockBlocked = false;
try {
    $lockProbe->prepare('SELECT id FROM seller_withdrawals WHERE id=? FOR UPDATE NOWAIT')->execute([$firstRequest]);
} catch (PDOException $e) {
    $withdrawalLockBlocked = (int)($e->errorInfo[1] ?? 0) === 3572;
}
$lockProbe->rollBack();
assert_true($withdrawalLockBlocked, 'A second database session must not concurrently change a withdrawal already locked for review.');
$partial->commit();
$lockProbe->beginTransaction();
$lockProbe->prepare('SELECT id FROM seller_withdrawals WHERE id=? FOR UPDATE NOWAIT')->execute([$firstRequest]);
$lockProbe->commit();

// Exercise the same withdrawal decision service used by the admin route.
seller_review_withdrawal($firstRequest,'approved',$userId,'Approved in integration test');
$approvedState=$partial->prepare('SELECT status,admin_note FROM seller_withdrawals WHERE id=?');$approvedState->execute([$firstRequest]);$approvedRow=$approvedState->fetch(PDO::FETCH_ASSOC);
assert_true($approvedRow!==false&&$approvedRow['status']==='approved'&&$approvedRow['admin_note']==='Approved in integration test','Admin approval must move a pending withdrawal to approved and persist its note.');
seller_review_withdrawal($firstRequest,'paid',$userId,'Payout sent');
$paidState=$partial->prepare('SELECT status,admin_note FROM seller_withdrawals WHERE id=?');$paidState->execute([$firstRequest]);$paidRow=$paidState->fetch(PDO::FETCH_ASSOC);
assert_true($paidRow!==false&&$paidRow['status']==='paid'&&$paidRow['admin_note']==='Payout sent','Admin payout completion must move an approved withdrawal to paid.');
$payoutCount=$partial->prepare("SELECT COUNT(*) FROM seller_ledger WHERE withdrawal_id=? AND entry_type='withdrawal'");$payoutCount->execute([$firstRequest]);
assert_true((int)$payoutCount->fetchColumn()===1,'Completing a payout must create exactly one withdrawal ledger debit.');
$paidEventCount=$partial->prepare("SELECT COUNT(*) FROM seller_withdrawal_events WHERE withdrawal_id=? AND to_status IN ('approved','paid')");$paidEventCount->execute([$firstRequest]);
assert_true((int)$paidEventCount->fetchColumn()===2,'Approval and payout completion must each create an audit event.');

// A refund or chargeback after a withdrawal request must not allow the reserved payout to overdraw the seller ledger.
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'sale_credit',10,'available')")->execute([$sellerId]);
$reservedBeforeExposedRequest=seller_financial_summary($sellerId)['reservedBalance'];
$exposedRequest=seller_request_withdrawal($sellerId,8,'Refund race payout test');
seller_review_withdrawal($exposedRequest,'approved',$userId,'Approve while funds are available');
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'refund_debit',-100,'available')")->execute([$sellerId]);
$insufficientPayoutBlocked=false;
try{seller_review_withdrawal($exposedRequest,'paid',$userId,'Should not pay after refund');}catch(RuntimeException $e){$insufficientPayoutBlocked=str_contains($e->getMessage(),'bekleyen ödeme taleplerini');}
assert_true($insufficientPayoutBlocked,'An approved withdrawal must not be paid when a later refund makes total reserved payouts exceed the ledger balance.');
$stillApproved=$partial->prepare('SELECT status FROM seller_withdrawals WHERE id=?');$stillApproved->execute([$exposedRequest]);
assert_true($stillApproved->fetchColumn()==='approved','A payout blocked by insufficient post-refund balance must remain approved.');
seller_review_withdrawal($exposedRequest,'rejected',$userId,'Release payout after refund');
assert_true(abs(seller_financial_summary($sellerId)['reservedBalance']-$reservedBeforeExposedRequest)<0.001,'Rejecting an underfunded payout must release exactly its own reservation.');

$invalidTransitionRejected=false;
try{seller_review_withdrawal($firstRequest,'rejected',$userId,'Invalid after payout');}catch(RuntimeException $e){$invalidTransitionRejected=true;}
assert_true($invalidTransitionRejected,'A paid withdrawal must not transition to rejected.');
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'sale_credit',100,'available')")->execute([$sellerId]);
$rejectRequest=seller_request_withdrawal($sellerId,7,'Reject path test');
$beforeReject=seller_financial_summary($sellerId)['reservedBalance'];
seller_review_withdrawal($rejectRequest,'rejected',$userId,'Rejected in integration test');
$rejectedState=$partial->prepare('SELECT status,admin_note FROM seller_withdrawals WHERE id=?');$rejectedState->execute([$rejectRequest]);$rejectedRow=$rejectedState->fetch(PDO::FETCH_ASSOC);
assert_true($rejectedRow!==false&&$rejectedRow['status']==='rejected'&&$rejectedRow['admin_note']==='Rejected in integration test','Admin rejection must persist the rejected state and note.');
$afterReject=seller_financial_summary($sellerId)['reservedBalance'];
assert_true(abs(($beforeReject-$afterReject)-7)<0.001,'Rejecting a withdrawal must release its reserved balance.');
$rejectEvent=$partial->prepare("SELECT from_status,to_status,admin_user_id,note FROM seller_withdrawal_events WHERE withdrawal_id=? ORDER BY id DESC LIMIT 1");$rejectEvent->execute([$rejectRequest]);$rejectAudit=$rejectEvent->fetch(PDO::FETCH_ASSOC);
assert_true($rejectAudit!==false&&$rejectAudit['from_status']==='pending'&&$rejectAudit['to_status']==='rejected'&&(int)$rejectAudit['admin_user_id']===$userId&&$rejectAudit['note']==='Rejected in integration test','Withdrawal rejection must record its actor, transition and note.');
 
// The review service must preserve caller-owned transactions and roll back failed audit writes.
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,NULL,'sale_credit',3,'available')")->execute([$sellerId]);
$rollbackRequest=seller_request_withdrawal($sellerId,3,'Rollback path test');
$reviewPdo=db();
$reviewPdo->beginTransaction();
seller_review_withdrawal($rollbackRequest,'approved',$userId,'Must be rolled back by caller');
assert_true($reviewPdo->inTransaction(),'Withdrawal review service must not commit a transaction it did not start.');
$reviewPdo->rollBack();
$rollbackState=$reviewPdo->prepare('SELECT status FROM seller_withdrawals WHERE id=?');$rollbackState->execute([$rollbackRequest]);
assert_true($rollbackState->fetchColumn()==='pending','Caller rollback must undo the withdrawal status update.');
$rollbackEvents=$reviewPdo->prepare("SELECT COUNT(*) FROM seller_withdrawal_events WHERE withdrawal_id=? AND from_status='pending' AND to_status='approved'");$rollbackEvents->execute([$rollbackRequest]);
assert_true((int)$rollbackEvents->fetchColumn()===0,'Caller rollback must undo the approval audit event.');
$initialEvents=$reviewPdo->prepare("SELECT COUNT(*) FROM seller_withdrawal_events WHERE withdrawal_id=? AND from_status='created' AND to_status='pending'");$initialEvents->execute([$rollbackRequest]);
assert_true((int)$initialEvents->fetchColumn()===1,'Caller rollback must preserve the original withdrawal creation audit event.');
$failedAuditRequest=seller_request_withdrawal($sellerId,3,'Failed audit path test');
$failedAuditRolledBack=false;
try{seller_review_withdrawal($failedAuditRequest,'approved',999999,'Invalid admin foreign key');}catch(PDOException $e){$failedAuditRolledBack=true;}
assert_true($failedAuditRolledBack,'An invalid audit actor must cause the review transaction to fail.');
$failedAuditState=$reviewPdo->prepare('SELECT status FROM seller_withdrawals WHERE id=?');$failedAuditState->execute([$failedAuditRequest]);
assert_true($failedAuditState->fetchColumn()==='pending','Failed audit insertion must roll back the withdrawal status change.');
$failedAuditEvents=$reviewPdo->prepare("SELECT COUNT(*) FROM seller_withdrawal_events WHERE withdrawal_id=? AND from_status='pending' AND to_status='approved'");$failedAuditEvents->execute([$failedAuditRequest]);
assert_true((int)$failedAuditEvents->fetchColumn()===0,'Failed audit insertion must not leave a partial approval event.');
$failedCreationEvents=$reviewPdo->prepare("SELECT COUNT(*) FROM seller_withdrawal_events WHERE withdrawal_id=? AND from_status='created' AND to_status='pending'");$failedCreationEvents->execute([$failedAuditRequest]);
assert_true((int)$failedCreationEvents->fetchColumn()===1,'Failed review must preserve the original withdrawal creation audit event.');



require_once $root . '/app/backup.php';
$single->exec("CREATE TABLE backup_probe(id INT AUTO_INCREMENT PRIMARY KEY,sample_text TEXT NOT NULL,payload VARBINARY(16) NOT NULL,optional_value VARCHAR(20) NULL) ENGINE=InnoDB");
$probe = $single->prepare("INSERT INTO backup_probe(sample_text,payload,optional_value) VALUES(?,?,NULL)");
$probe->execute(["O'Reilly test", hex2bin('00FF10')]);
$dump = implode('', iterator_to_array(database_backup_chunks($single), false));
assert_true(str_contains($dump, 'CREATE TABLE `backup_probe`'), 'Backup must include table structure.');
assert_true(str_contains($dump, "O\\'Reilly test"), 'Backup must safely quote apostrophes in text data.');
assert_true(str_contains($dump, '0x00ff10'), 'Backup must preserve binary data as hex literals.');
assert_true(str_contains($dump, 'SET FOREIGN_KEY_CHECKS=1;'), 'Backup must restore foreign-key checks at the end.');
// Payment callback URLs use the saved canonical origin, never the request Host header.
$partial->prepare("INSERT INTO settings(setting_key,setting_value) VALUES('site_url',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")->execute(['https://shop.example.test/subdir']);
$_SERVER['HTTP_HOST'] = 'attacker.example'; $_SERVER['HTTPS'] = 'off';
$callbackUrl = absolute_url('payment/iyzico-callback');
assert_true($callbackUrl === 'https://shop.example.test/subdir/payment/iyzico-callback', 'Payment callback URL must ignore untrusted Host headers and preserve the configured subdirectory.');
require_once $root . '/app/payments.php';
payment_attempt_reserve($orderId, 'paytr', 10.00, 'TEST-PAYMENT-ATTEMPT-1');
// Payment callback transactions serialize on both the order and provider-attempt rows.
$partial->beginTransaction();
$partial->prepare('SELECT id FROM orders WHERE id=? FOR UPDATE')->execute([$orderId]);
$lockProbe->beginTransaction();
$orderCallbackLockBlocked=false;
try{$lockProbe->prepare('SELECT id FROM orders WHERE id=? FOR UPDATE NOWAIT')->execute([$orderId]);}
catch(PDOException $e){$orderCallbackLockBlocked=(int)($e->errorInfo[1]??0)===3572;}
$lockProbe->rollBack();
assert_true($orderCallbackLockBlocked,'A concurrent payment callback must wait for the order lock before changing payment state.');
$partial->commit();
$lockProbe->beginTransaction();
$lockProbe->prepare('SELECT id FROM orders WHERE id=? FOR UPDATE NOWAIT')->execute([$orderId]);
$lockProbe->commit();

$partial->beginTransaction();
$partial->prepare("SELECT id FROM payment_transactions WHERE order_id=? AND provider='paytr' AND provider_reference=? FOR UPDATE")->execute([$orderId,'TEST-PAYMENT-ATTEMPT-1']);
$lockProbe->beginTransaction();
$paymentAttemptLockBlocked=false;
try{$lockProbe->prepare("SELECT id FROM payment_transactions WHERE order_id=? AND provider='paytr' AND provider_reference=? FOR UPDATE NOWAIT")->execute([$orderId,'TEST-PAYMENT-ATTEMPT-1']);}
catch(PDOException $e){$paymentAttemptLockBlocked=(int)($e->errorInfo[1]??0)===3572;}
$lockProbe->rollBack();
assert_true($paymentAttemptLockBlocked,'A concurrent payment callback must not change a provider attempt while it is being finalized.');
$partial->commit();
$lockProbe->beginTransaction();
$lockProbe->prepare("SELECT id FROM payment_transactions WHERE order_id=? AND provider='paytr' AND provider_reference=? FOR UPDATE NOWAIT")->execute([$orderId,'TEST-PAYMENT-ATTEMPT-1']);
$lockProbe->commit();
$blockedDuplicate = false;
try { payment_attempt_reserve($orderId, 'iyzico', 10.00, 'TEST-PAYMENT-ATTEMPT-2'); } catch (RuntimeException $e) {
    $blockedDuplicate = str_contains($e->getMessage(), 'bekleyen bir ödeme oturumu');
}
assert_true($blockedDuplicate, 'A second provider session must not be created while a payment attempt is pending.');
payment_attempt_fail($orderId, 'paytr', 'TEST-PAYMENT-ATTEMPT-1');
payment_attempt_reserve($orderId, 'iyzico', 10.00, 'TEST-PAYMENT-ATTEMPT-2');
$partial->exec("UPDATE payment_transactions SET created_at=DATE_SUB(NOW(),INTERVAL 31 MINUTE) WHERE provider_reference='TEST-PAYMENT-ATTEMPT-2'");
payment_attempt_reserve($orderId, 'paytr', 10.00, 'TEST-PAYMENT-ATTEMPT-3');
$attemptStates = $partial->query("SELECT provider_reference,status FROM payment_transactions WHERE order_id={$orderId} ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
assert_true(($attemptStates['TEST-PAYMENT-ATTEMPT-2']??'')==='expired'&&($attemptStates['TEST-PAYMENT-ATTEMPT-3']??'')==='pending', 'Expired payment attempts must release the order for a new session.');
payment_mark_paid($orderId, 'paytr', 'TEST-PAYMENT-ATTEMPT-3');
$paidOrder = $partial->prepare('SELECT payment_status,status FROM orders WHERE id=?');$paidOrder->execute([$orderId]);$paidState=$paidOrder->fetch(PDO::FETCH_ASSOC);
assert_true($paidState['payment_status']==='paid', 'The first verified payment must mark the order paid.');
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?, 'iyzico','TEST-DUPLICATE-CHARGE',10,'pending')")->execute([$orderId]);
payment_mark_paid($orderId, 'iyzico', 'TEST-DUPLICATE-CHARGE');
$duplicateState=$partial->prepare("SELECT status FROM payment_transactions WHERE provider_reference='TEST-DUPLICATE-CHARGE'");$duplicateState->execute();
assert_true($duplicateState->fetchColumn()==='duplicate_payment', 'A second provider charge must be flagged for manual refund reconciliation.');
$paidOrder->execute([$orderId]);$afterDuplicate=$paidOrder->fetch(PDO::FETCH_ASSOC);
assert_true($afterDuplicate['payment_status']==='paid'&&$afterDuplicate['status']==='manual_review', 'A duplicate callback must preserve paid status and flag the order for manual reconciliation without re-fulfilment.');
payment_mark_paid($orderId, 'paytr', 'TEST-PAYMENT-ATTEMPT-3');
$firstState=$partial->prepare("SELECT status FROM payment_transactions WHERE provider_reference='TEST-PAYMENT-ATTEMPT-3'");$firstState->execute();
assert_true($firstState->fetchColumn()==='success', 'A repeated callback for the same successful transaction must remain idempotent.');
// A verified success arriving after a failure callback must not fulfil against released stock.
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,'pending','unpaid')")->execute([$userId,'TEST-LATE-AFTER-FAILURE',12]);
$lateFailureOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,seller_id,seller_commission_rate,discount_amount,product_name,quantity,unit_price) VALUES(?,NULL,?,10,0,'Late payment seller item',1,12)")->execute([$lateFailureOrder,$sellerId]);
payment_attempt_reserve($lateFailureOrder,'paytr',12,'TEST-LATE-AFTER-FAILURE-PAY');
payment_attempt_fail($lateFailureOrder,'paytr','TEST-LATE-AFTER-FAILURE-PAY');
$failedBeforeLatePayment=$partial->prepare('SELECT status,payment_status FROM orders WHERE id=?');$failedBeforeLatePayment->execute([$lateFailureOrder]);$failedBeforeLateRow=$failedBeforeLatePayment->fetch(PDO::FETCH_ASSOC);
assert_true($failedBeforeLateRow['status']==='payment_failed'&&$failedBeforeLateRow['payment_status']==='failed','Failure callback must release the order into payment_failed state before the late success is processed.');
payment_mark_paid($lateFailureOrder,'paytr','TEST-LATE-AFTER-FAILURE-PAY');
$lateAfterFailureState=$partial->prepare('SELECT status,payment_status FROM orders WHERE id=?');$lateAfterFailureState->execute([$lateFailureOrder]);$lateAfterFailureRow=$lateAfterFailureState->fetch(PDO::FETCH_ASSOC);
assert_true($lateAfterFailureRow['status']==='manual_review'&&$lateAfterFailureRow['payment_status']==='paid','A verified payment received after a failure callback must be held for manual review rather than automatically fulfilled.');
$lateAfterFailureLedger=$partial->prepare("SELECT COUNT(*) FROM seller_ledger WHERE order_id=? AND entry_type IN ('sale_credit','platform_commission')");$lateAfterFailureLedger->execute([$lateFailureOrder]);
assert_true((int)$lateAfterFailureLedger->fetchColumn()===0,'A late payment held for manual review must not create seller earnings before fulfilment is reconciled.');
// A late failure notification must never downgrade an order whose payment was already verified.
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,'pending','unpaid')")->execute([$userId,'TEST-LATE-FAILURE-AFTER-PAID',15]);
$lateFailureAfterPaidOrder=(int)$partial->lastInsertId();
payment_attempt_reserve($lateFailureAfterPaidOrder,'paytr',15,'TEST-LATE-FAILURE-AFTER-PAID-PAY');
payment_mark_paid($lateFailureAfterPaidOrder,'paytr','TEST-LATE-FAILURE-AFTER-PAID-PAY');
payment_attempt_fail($lateFailureAfterPaidOrder,'paytr','TEST-LATE-FAILURE-AFTER-PAID-PAY');
$lateFailureAfterPaidState=$partial->prepare('SELECT status,payment_status FROM orders WHERE id=?');$lateFailureAfterPaidState->execute([$lateFailureAfterPaidOrder]);$lateFailureAfterPaidRow=$lateFailureAfterPaidState->fetch(PDO::FETCH_ASSOC);
assert_true($lateFailureAfterPaidRow['payment_status']==='paid'&&$lateFailureAfterPaidRow['status']==='processing','A late failure callback must not downgrade a successfully paid order.');
$lateFailureAttempt=$partial->prepare("SELECT status FROM payment_transactions WHERE provider_reference='TEST-LATE-FAILURE-AFTER-PAID-PAY'");$lateFailureAttempt->execute();
assert_true($lateFailureAttempt->fetchColumn()==='success','A failure callback received after success must preserve the successful provider-attempt state.');
payment_attempt_fail($lateFailureAfterPaidOrder,'paytr','TEST-LATE-FAILURE-AFTER-PAID-PAY');
$lateFailureAfterPaidState->execute([$lateFailureAfterPaidOrder]);$lateFailureAfterPaidRow=$lateFailureAfterPaidState->fetch(PDO::FETCH_ASSOC);
assert_true($lateFailureAfterPaidRow['payment_status']==='paid'&&$lateFailureAfterPaidRow['status']==='processing','Repeated late failure callbacks must remain harmless and idempotent.');
// Refund ledger reversals: pending seller credit is cancelled; available credit is debited.
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,?,?)")->execute([$userId,'TEST-REFUND-PENDING',10,'processing','paid']);
$refundPendingOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,?,'sale_credit',10,'pending')")->execute([$sellerId,$refundPendingOrder]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,?,'platform_commission',-1,'settled')")->execute([$sellerId,$refundPendingOrder]);
$appPdo=db();$appPdo->beginTransaction();seller_reverse_refunded_order($refundPendingOrder);$appPdo->commit();
$pendingLedger=$partial->prepare("SELECT entry_type,amount,status FROM seller_ledger WHERE order_id=? ORDER BY entry_type");$pendingLedger->execute([$refundPendingOrder]);$pendingEntries=$pendingLedger->fetchAll(PDO::FETCH_UNIQUE);
assert_true(($pendingEntries['sale_credit']['status']??'')==='reversed', 'Refund must reverse pending seller credit.');
assert_true((float)($pendingEntries['commission_reversal']['amount']??0)===1.0, 'Refund must reverse the platform commission.');
assert_true(!isset($pendingEntries['refund_debit']), 'Pending seller credit must not create an available-balance debit.');
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,?,?)")->execute([$userId,'TEST-REFUND-AVAILABLE',8,'processing','paid']);
$refundAvailableOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,?,'sale_credit',8,'available')")->execute([$sellerId,$refundAvailableOrder]);
$partial->prepare("INSERT INTO seller_ledger(seller_id,order_id,entry_type,amount,status) VALUES(?,?,'platform_commission',-2,'settled')")->execute([$sellerId,$refundAvailableOrder]);
$appPdo->beginTransaction();seller_reverse_refunded_order($refundAvailableOrder);$appPdo->commit();
$availableLedger=$partial->prepare("SELECT entry_type,amount,status FROM seller_ledger WHERE order_id=? ORDER BY entry_type");$availableLedger->execute([$refundAvailableOrder]);$availableEntries=$availableLedger->fetchAll(PDO::FETCH_UNIQUE);
assert_true((float)($availableEntries['refund_debit']['amount']??0)===-8.0&&($availableEntries['refund_debit']['status']??'')==='available', 'Refund must debit already available seller credit.');
$appPdo->beginTransaction();seller_reverse_refunded_order($refundAvailableOrder);$appPdo->commit();
$reversalCount=$partial->prepare("SELECT COUNT(*) FROM seller_ledger WHERE order_id=? AND entry_type IN ('refund_debit','commission_reversal')");$reversalCount->execute([$refundAvailableOrder]);
assert_true((int)$reversalCount->fetchColumn()===2, 'Repeated refund processing must not duplicate reversal entries.');

// Expired orders release coupon usage and pending payment attempts exactly once.
$partial->prepare("INSERT INTO coupons(code,discount_type,discount_value,usage_limit,usage_count,status) VALUES('TIMEOUT10','fixed',10,10,1,'active')")->execute();
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,discount_total,coupon_code,total,status,payment_status,created_at) VALUES(?,?,?,?,?,?,'pending','unpaid',DATE_SUB(NOW(),INTERVAL 31 MINUTE))")->execute([$userId,'TEST-COUPON-EXPIRE',10,10,'TIMEOUT10',0]);
$expiredCouponOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?,'paytr','TEST-EXPIRED-ATTEMPT',0,'pending')")->execute([$expiredCouponOrder]);
$appPdo=db();
$appPdo->beginTransaction();expire_stale_orders($appPdo);$appPdo->commit();
$expiredState=$partial->prepare('SELECT status,coupon_usage_released FROM orders WHERE id=?');$expiredState->execute([$expiredCouponOrder]);$expiredRow=$expiredState->fetch(PDO::FETCH_ASSOC);
assert_true($expiredRow['status']==='expired'&&(int)$expiredRow['coupon_usage_released']===1,'Timed-out order must be expired and coupon release marked.');
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='TIMEOUT10'")->fetchColumn()===0,'Timed-out order must decrement coupon usage exactly once.');
assert_true($partial->query("SELECT status FROM payment_transactions WHERE provider_reference='TEST-EXPIRED-ATTEMPT'")->fetchColumn()==='expired','Pending payment attempt must expire with its order.');
$appPdo->beginTransaction();expire_stale_orders($appPdo);$appPdo->commit();
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='TIMEOUT10'")->fetchColumn()===0,'Repeated timeout cleanup must not decrement coupon usage twice.');
// A late verified payment restores the released coupon usage exactly once and requires manual review.
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,discount_total,coupon_code,total,status,payment_status,coupon_usage_released) VALUES(?,?,?,?,?,?,'expired','unpaid',1)")->execute([$userId,'TEST-LATE-COUPON',10,5,'TIMEOUT10',5]);
$lateOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?,'paytr','TEST-LATE-COUPON-PAY',5,'pending')")->execute([$lateOrder]);
payment_mark_paid($lateOrder,'paytr','TEST-LATE-COUPON-PAY');
$lateState=$partial->prepare('SELECT status,payment_status,coupon_usage_released FROM orders WHERE id=?');$lateState->execute([$lateOrder]);$lateRow=$lateState->fetch(PDO::FETCH_ASSOC);
assert_true($lateRow['status']==='manual_review'&&$lateRow['payment_status']==='paid'&&(int)$lateRow['coupon_usage_released']===0,'Late payment must be paid but held for manual review, with coupon release cleared.');
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='TIMEOUT10'")->fetchColumn()===1,'Late verified payment must restore coupon usage exactly once.');
payment_mark_paid($lateOrder,'paytr','TEST-LATE-COUPON-PAY');
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='TIMEOUT10'")->fetchColumn()===1,'Repeated late payment callback must not restore coupon usage twice.');
// Seller earnings are recorded in the same transaction as payment acceptance.
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,'pending','unpaid')")->execute([$userId,'TEST-PAID-SELLER-LEDGER',20]);
$sellerPaidOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,seller_id,seller_commission_rate,discount_amount,product_name,quantity,unit_price) VALUES(?,NULL,?,10,0,'Seller item',1,20)")->execute([$sellerPaidOrder,$sellerId]);
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?,'paytr','TEST-SELLER-LEDGER-PAY',20,'pending')")->execute([$sellerPaidOrder]);
payment_mark_paid($sellerPaidOrder,'paytr','TEST-SELLER-LEDGER-PAY');
$sellerCredit=$partial->prepare("SELECT amount,status FROM seller_ledger WHERE order_id=? AND seller_id=? AND entry_type='sale_credit'");$sellerCredit->execute([$sellerPaidOrder,$sellerId]);$sellerCreditRow=$sellerCredit->fetch(PDO::FETCH_ASSOC);
assert_true($sellerCreditRow!==false&&(float)$sellerCreditRow['amount']===18.0,'Successful marketplace payment must create the seller credit before fulfillment can race with a refund.');

// Commission and seller credit must reconcile exactly to the gross order-item amount at cent precision.
$partial->prepare("INSERT INTO orders(user_id,order_no,total,status,payment_status) VALUES(?,?,?,'processing','paid')")->execute([$userId,'TEST-SELLER-ROUNDING',0.05]);
$roundingOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,seller_id,seller_commission_rate,discount_amount,product_name,quantity,unit_price) VALUES(?,NULL,?,10,0,'Rounding item',1,0.05)")->execute([$roundingOrder,$sellerId]);
seller_record_paid_order($roundingOrder);
$roundingRows=$partial->prepare("SELECT entry_type,amount FROM seller_ledger WHERE order_id=? AND seller_id=? AND entry_type IN ('sale_credit','platform_commission') ORDER BY entry_type");$roundingRows->execute([$roundingOrder,$sellerId]);$roundingEntries=$roundingRows->fetchAll(PDO::FETCH_KEY_PAIR);
assert_true((float)($roundingEntries['sale_credit']??0)===0.04&&(float)($roundingEntries['platform_commission']??0)===-0.01,'Seller net and platform commission must round to the original gross amount without creating or losing a cent.');
seller_record_paid_order($roundingOrder);
$roundingCount=$partial->prepare("SELECT COUNT(*) FROM seller_ledger WHERE order_id=? AND seller_id=? AND entry_type IN ('sale_credit','platform_commission')");$roundingCount->execute([$roundingOrder,$sellerId]);
assert_true((int)$roundingCount->fetchColumn()===2,'Repeated seller accounting must not duplicate rounded credit or commission entries.');
// A refund committed before fulfilment must never be overwritten or delivered afterward.
$appPdo->beginTransaction();seller_reverse_refunded_order($sellerPaidOrder);$appPdo->prepare("UPDATE orders SET status='refunded' WHERE id=?")->execute([$sellerPaidOrder]);$appPdo->commit();
$refusedFulfillment=false;try{fulfill_paid_order($sellerPaidOrder);}catch(RuntimeException $e){$refusedFulfillment=str_contains($e->getMessage(),'sipariş durumunda');}
assert_true($refusedFulfillment,'A refunded order must be blocked from late fulfilment.');
assert_true($partial->query("SELECT status FROM orders WHERE id={$sellerPaidOrder}")->fetchColumn()==='refunded','A fulfilment race must not overwrite the refunded order state.');
// End-to-end database checks for coupon arithmetic, stock reservation and expiry release.
$partial->prepare("INSERT INTO categories(name,slug,status) VALUES('Digital Test','digital-test','active')")->execute();
$categoryId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO products(category_id,name,slug,price,delivery_type,status) VALUES(?, 'Reservation Test Product','reservation-test-product',100,'automatic','active')")->execute([$categoryId]);
$productId=(int)$partial->lastInsertId();

$partial->prepare("INSERT INTO coupons(code,discount_type,discount_value,min_order,max_discount,usage_limit,usage_count,status) VALUES('PERCENTTEST','percent',25,50,15,10,0,'active'),('FIXEDTEST','fixed',150,0,NULL,10,0,'active'),('LIMITTEST','percent',10,0,NULL,1,1,'active')")->execute();
$percentQuote=coupon_quote($partial,'PERCENTTEST',100,true);
assert_true(abs($percentQuote['discount']-15.0)<0.001&&abs($percentQuote['total']-85.0)<0.001,'Percentage coupon must honor the configured maximum discount.');
$fixedQuote=coupon_quote($partial,'FIXEDTEST',100,true);
assert_true(abs($fixedQuote['discount']-100.0)<0.001&&abs($fixedQuote['total'])<0.001,'Fixed coupon discount must be capped at the cart subtotal.');
$minimumRejected=false;
try{coupon_quote($partial,'PERCENTTEST',49.99);}catch(RuntimeException $e){$minimumRejected=str_contains($e->getMessage(),'en az');}
assert_true($minimumRejected,'Coupon minimum-order requirement must be enforced.');
$usageLimitRejected=false;
try{coupon_quote($partial,'LIMITTEST',100);}catch(RuntimeException $e){$usageLimitRejected=str_contains($e->getMessage(),'limiti dolmuş');}
assert_true($usageLimitRejected,'Coupon usage limit must be enforced.');

// Reserve two unique stock codes in one transaction. A second order cannot see or claim them.
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status) VALUES(?, 'cipher-a','nonce-a','tag-a',?,'available'),(?, 'cipher-b','nonce-b','tag-b',?,'available')")->execute([$productId,hash('sha256','TEST-CODE-A'),$productId,hash('sha256','TEST-CODE-B')]);
$stockOrderNo='EP-RESERVE-'.strtoupper(bin2hex(random_bytes(3)));
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,total,status,payment_status) VALUES(?,?,200,200,'pending','unpaid')")->execute([$userId,$stockOrderNo]);
$stockOrderId=(int)$partial->lastInsertId();
$partial->beginTransaction();
$stockLock=$partial->prepare("SELECT id FROM inventory_codes WHERE product_id=? AND status='available' ORDER BY id LIMIT 2 FOR UPDATE");
$stockLock->execute([$productId]);$reservedIds=$stockLock->fetchAll(PDO::FETCH_COLUMN);
assert_true(count($reservedIds)===2,'Checkout reservation must lock the requested number of available stock codes.');
$reserveStock=$partial->prepare("UPDATE inventory_codes SET status='reserved',reserved_order_id=?,reserved_until=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE id=? AND status='available'");
foreach($reservedIds as $stockId)$reserveStock->execute([$stockOrderId,(int)$stockId]);
$partial->commit();
$availableAfterReserve=$partial->prepare("SELECT COUNT(*) FROM inventory_codes WHERE product_id=? AND status='available'");
$availableAfterReserve->execute([$productId]);
assert_true((int)$availableAfterReserve->fetchColumn()===0,'Reserved stock must immediately disappear from available inventory.');
$secondOrderLock=$partial->prepare("SELECT id FROM inventory_codes WHERE product_id=? AND status='available' ORDER BY id LIMIT 1 FOR UPDATE");
$secondOrderLock->execute([$productId]);
assert_true($secondOrderLock->fetchColumn()===false,'A second order must not be able to reserve codes already held by the first order.');

// Expiry must release stock and reverse exactly one coupon usage, idempotently.
$partial->prepare("INSERT INTO coupons(code,discount_type,discount_value,usage_limit,usage_count,status) VALUES('EXPIREDRESERVE','fixed',10,10,1,'active')")->execute();
$expiredCouponOrderNo='EP-EXPIRED-'.strtoupper(bin2hex(random_bytes(3)));
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,discount_total,coupon_code,coupon_usage_released,total,status,payment_status,created_at) VALUES(?,?,100,10,'EXPIREDRESERVE',0,90,'pending','unpaid',DATE_SUB(NOW(),INTERVAL 2 HOUR))")->execute([$userId,$expiredCouponOrderNo]);
$expiredOrderId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status,reserved_order_id,reserved_until) VALUES(?, 'cipher-expired','nonce-expired','tag-expired',?,'reserved',?,DATE_SUB(NOW(),INTERVAL 1 MINUTE))")->execute([$productId,hash('sha256','TEST-CODE-EXPIRED'),$expiredOrderId]);
$partial->beginTransaction();expire_stale_orders($partial);$partial->commit();
$expiredState=$partial->prepare("SELECT status,coupon_usage_released FROM orders WHERE id=?");$expiredState->execute([$expiredOrderId]);$expiredRow=$expiredState->fetch(PDO::FETCH_ASSOC);
assert_true($expiredRow!==false&&$expiredRow['status']==='expired'&&(int)$expiredRow['coupon_usage_released']===1,'Expired unpaid orders must be marked expired and their coupon usage release recorded.');
$releasedStock=$partial->prepare("SELECT status,reserved_order_id,reserved_until FROM inventory_codes WHERE code_hash=?");$releasedStock->execute([hash('sha256','TEST-CODE-EXPIRED')]);$releasedRow=$releasedStock->fetch(PDO::FETCH_ASSOC);
assert_true($releasedRow!==false&&$releasedRow['status']==='available'&&$releasedRow['reserved_order_id']===null&&$releasedRow['reserved_until']===null,'Expired order inventory must return to available stock.');
$releasedCoupon=(int)$partial->query("SELECT usage_count FROM coupons WHERE code='EXPIREDRESERVE'")->fetchColumn();
assert_true($releasedCoupon===0,'Expiring an unpaid order must restore its coupon usage count.');
$partial->beginTransaction();expire_stale_orders($partial);$partial->commit();
$releasedCouponAgain=(int)$partial->query("SELECT usage_count FROM coupons WHERE code='EXPIREDRESERVE'")->fetchColumn();
assert_true($releasedCouponAgain===0,'Repeated expiry cleanup must not decrement coupon usage more than once.');

// iyzico success: only the provider-verified transaction may mark the order paid and deliver reserved codes.
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,total,status,payment_status) VALUES(?, 'TEST-IYZICO-SUCCESS',25,25,'pending','unpaid')")->execute([$userId]);
$iyzicoSuccessOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,discount_amount,product_name,quantity,unit_price) VALUES(?,?,0,'iyzico automatic item',1,25)")->execute([$iyzicoSuccessOrder,$productId]);
[$iyzicoCipher,$iyzicoNonce,$iyzicoTag,$iyzicoHash]=inventory_encrypt('TEST-IYZICO-CODE');
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status,reserved_order_id,reserved_until) VALUES(?,?,?,?,?,'reserved',?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))")->execute([$productId,$iyzicoCipher,$iyzicoNonce,$iyzicoTag,$iyzicoHash,$iyzicoSuccessOrder]);
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?,'iyzico','TEST-IYZICO-TOKEN-SUCCESS',25,'pending')")->execute([$iyzicoSuccessOrder]);
$deliveryBeforePayment=$partial->prepare('SELECT COUNT(*) FROM order_deliveries WHERE order_id=? AND inventory_code_id IS NOT NULL');$deliveryBeforePayment->execute([$iyzicoSuccessOrder]);
assert_true((int)$deliveryBeforePayment->fetchColumn()===0,'A digital delivery record must not exist before payment is verified.');

payment_mark_paid($iyzicoSuccessOrder,'iyzico','TEST-IYZICO-TOKEN-SUCCESS');
$iyzicoSuccessState=$partial->prepare('SELECT payment_status,status FROM orders WHERE id=?');$iyzicoSuccessState->execute([$iyzicoSuccessOrder]);$iyzicoSuccessRow=$iyzicoSuccessState->fetch(PDO::FETCH_ASSOC);
assert_true($iyzicoSuccessRow!==false&&$iyzicoSuccessRow['payment_status']==='paid'&&$iyzicoSuccessRow['status']==='delivered','A verified iyzico payment must mark the order paid and automatically deliver its reserved digital code.');
$iyzicoCode=$partial->prepare("SELECT status,sold_order_id,reserved_order_id FROM inventory_codes WHERE code_hash=?");$iyzicoCode->execute([hash('sha256','TEST-IYZICO-CODE')]);$iyzicoCodeRow=$iyzicoCode->fetch(PDO::FETCH_ASSOC);
$deliveryRecord=$partial->prepare('SELECT d.order_id,d.order_item_id,d.inventory_code_id,d.code_ciphertext,d.code_nonce,d.code_tag FROM order_deliveries d WHERE d.order_id=? AND d.inventory_code_id IS NOT NULL');$deliveryRecord->execute([$iyzicoSuccessOrder]);$deliveryRow=$deliveryRecord->fetch(PDO::FETCH_ASSOC);
assert_true($deliveryRow!==false&&(int)$deliveryRow['order_id']===$iyzicoSuccessOrder&&(int)$deliveryRow['inventory_code_id']>0,'Successful payment must create a durable delivery record linked to the exact order and inventory code.');
assert_true(inventory_decrypt($deliveryRow)==='TEST-IYZICO-CODE','The encrypted delivery record must decrypt to the purchased digital code for the customer order view.');
$deliveryOwner=$partial->prepare('SELECT COUNT(*) FROM orders WHERE id=? AND user_id=?');$deliveryOwner->execute([$iyzicoSuccessOrder,$userId]);
assert_true((int)$deliveryOwner->fetchColumn()===1,'The purchaser must own the order whose delivery record is displayed.');
$deliveryOtherUser=$partial->prepare('SELECT COUNT(*) FROM orders WHERE id=? AND user_id=?');$deliveryOtherUser->execute([$iyzicoSuccessOrder,99999999]);
assert_true((int)$deliveryOtherUser->fetchColumn()===0,'A different account must not be able to access the delivered order.');

assert_true($iyzicoCodeRow!==false&&$iyzicoCodeRow['status']==='sold'&&(int)$iyzicoCodeRow['sold_order_id']===$iyzicoSuccessOrder&&$iyzicoCodeRow['reserved_order_id']===null,'Successful iyzico fulfilment must convert the reserved code to sold.');
payment_mark_paid($iyzicoSuccessOrder,'iyzico','TEST-IYZICO-TOKEN-SUCCESS');
assert_true((int)$partial->query("SELECT COUNT(*) FROM inventory_codes WHERE code_hash='".hash('sha256','TEST-IYZICO-CODE')."' AND status='sold'")->fetchColumn()===1,'Repeated successful iyzico callback must not deliver a code twice.');
assert_true((int)$partial->query("SELECT COUNT(*) FROM order_deliveries WHERE order_id=".$iyzicoSuccessOrder." AND inventory_code_id IS NOT NULL")->fetchColumn()===1,'Repeated successful callback must not create duplicate delivery records.');


// iyzico failure: release reserved stock and coupon usage once; retries must remain idempotent.
$partial->prepare("INSERT INTO coupons(code,discount_type,discount_value,usage_limit,usage_count,status) VALUES('IYZFAIL10','fixed',10,10,1,'active')")->execute();
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,discount_total,coupon_code,total,status,payment_status) VALUES(?, 'TEST-IYZICO-FAIL',35,10,'IYZFAIL10',25,'pending','unpaid')")->execute([$userId]);
$iyzicoFailedOrder=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,discount_amount,product_name,quantity,unit_price) VALUES(?,?,10,'iyzico failed item',1,35)")->execute([$iyzicoFailedOrder,$productId]);
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status,reserved_order_id,reserved_until) VALUES(?, 'cipher-iyzico-fail','nonce-iyzico-fail','tag-iyzico-fail',?,'reserved',?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))")->execute([$productId,hash('sha256','TEST-IYZICO-FAILED-CODE'),$iyzicoFailedOrder]);
$partial->prepare("INSERT INTO payment_transactions(order_id,provider,provider_reference,amount,status) VALUES(?,'iyzico','TEST-IYZICO-TOKEN-FAIL',25,'pending')")->execute([$iyzicoFailedOrder]);
payment_attempt_fail($iyzicoFailedOrder,'iyzico','TEST-IYZICO-TOKEN-FAIL');
$iyzicoFailedState=$partial->prepare('SELECT payment_status,status,coupon_usage_released FROM orders WHERE id=?');$iyzicoFailedState->execute([$iyzicoFailedOrder]);$iyzicoFailedRow=$iyzicoFailedState->fetch(PDO::FETCH_ASSOC);
assert_true($iyzicoFailedRow!==false&&$iyzicoFailedRow['payment_status']==='failed'&&$iyzicoFailedRow['status']==='payment_failed'&&(int)$iyzicoFailedRow['coupon_usage_released']===1,'Failed iyzico payment must mark the order failed and record coupon release.');
$iyzicoReleasedCode=$partial->prepare("SELECT status,reserved_order_id,reserved_until FROM inventory_codes WHERE code_hash=?");$iyzicoReleasedCode->execute([hash('sha256','TEST-IYZICO-FAILED-CODE')]);$iyzicoReleasedRow=$iyzicoReleasedCode->fetch(PDO::FETCH_ASSOC);
assert_true($iyzicoReleasedRow!==false&&$iyzicoReleasedRow['status']==='available'&&$iyzicoReleasedRow['reserved_order_id']===null&&$iyzicoReleasedRow['reserved_until']===null,'Failed iyzico payment must release its reserved digital code.');
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='IYZFAIL10'")->fetchColumn()===0,'Failed iyzico payment must release coupon usage.');
payment_attempt_fail($iyzicoFailedOrder,'iyzico','TEST-IYZICO-TOKEN-FAIL');
assert_true((int)$partial->query("SELECT usage_count FROM coupons WHERE code='IYZFAIL10'")->fetchColumn()===0,'Repeated failed iyzico callback must not release coupon usage twice.');
assert_true((int)$partial->query("SELECT COUNT(*) FROM inventory_codes WHERE code_hash='".hash('sha256','TEST-IYZICO-FAILED-CODE')."' AND status='available'")->fetchColumn()===1,'Repeated failed iyzico callback must leave released stock unchanged.');

// A paid manual-review order must be recoverable after stock is replenished.
$partial->prepare("INSERT INTO categories(name,slug,status) VALUES('Retry Test','retry-test','active')")->execute();
$retryCategoryId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO products(category_id,name,slug,price,delivery_type,status) VALUES(?, 'Retry Delivery Product','retry-delivery-product',40,'automatic','active')")->execute([$retryCategoryId]);
$retryProductId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,total,status,payment_status) VALUES(?, 'TEST-RETRY-FULFILMENT',80,80,'manual_review','paid')")->execute([$userId]);
$retryOrderId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,discount_amount,product_name,quantity,unit_price) VALUES(?,?,0,'retry automatic item',2,40)")->execute([$retryOrderId,$retryProductId]);
[$retryCipherA,$retryNonceA,$retryTagA,$retryHashA]=inventory_encrypt('TEST-RETRY-CODE-A');
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status) VALUES(?,?,?,?,?,'available')")->execute([$retryProductId,$retryCipherA,$retryNonceA,$retryTagA,$retryHashA]);

$insufficientRetryStock=false;
try { restore_paid_order_reservations($retryOrderId); } catch (RuntimeException $e) {
    $insufficientRetryStock=str_contains($e->getMessage(),'Yeterli boş stok yok');
}
assert_true($insufficientRetryStock,'Retry reservation must fail clearly when the full quantity is not available.');
$retryState=$partial->prepare('SELECT status FROM orders WHERE id=?');$retryState->execute([$retryOrderId]);
assert_true($retryState->fetchColumn()==='manual_review','A failed stock restoration must leave the order in manual review.');
$retryStock=$partial->prepare("SELECT SUM(status='available'),SUM(status='reserved') FROM inventory_codes WHERE product_id=?");$retryStock->execute([$retryProductId]);$retryStockCounts=$retryStock->fetch(PDO::FETCH_NUM);
assert_true((int)$retryStockCounts[0]===1&&(int)$retryStockCounts[1]===0,'Insufficient-stock retry must roll back every partial reservation.');

[$retryCipherB,$retryNonceB,$retryTagB,$retryHashB]=inventory_encrypt('TEST-RETRY-CODE-B');
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status) VALUES(?,?,?,?,?,'available')")->execute([$retryProductId,$retryCipherB,$retryNonceB,$retryTagB,$retryHashB]);
restore_paid_order_reservations($retryOrderId);
$retryState->execute([$retryOrderId]);
assert_true($retryState->fetchColumn()==='processing','Successful stock restoration must move a paid manual-review order back to processing.');
$retryStock->execute([$retryProductId]);$retryStockCounts=$retryStock->fetch(PDO::FETCH_NUM);
assert_true((int)$retryStockCounts[0]===0&&(int)$retryStockCounts[1]===2,'Successful retry must reserve the complete ordered quantity.');
fulfill_paid_order($retryOrderId);
$retryState->execute([$retryOrderId]);
assert_true($retryState->fetchColumn()==='delivered','A restored paid order must complete automatic fulfilment.');
$retryDeliveries=$partial->prepare('SELECT COUNT(*) FROM order_deliveries WHERE order_id=? AND inventory_code_id IS NOT NULL');$retryDeliveries->execute([$retryOrderId]);
assert_true((int)$retryDeliveries->fetchColumn()===2,'Retry fulfilment must create one durable delivery record per purchased code.');
restore_paid_order_reservations($retryOrderId);
fulfill_paid_order($retryOrderId);
$retryDeliveries->execute([$retryOrderId]);
assert_true((int)$retryDeliveries->fetchColumn()===2,'Repeated retry must not create duplicate delivery records.');

// A pending refund request must block every direct fulfilment/retry entry point.
$refundGuardOrderNo='TEST-REFUND-GUARD-'.strtoupper(bin2hex(random_bytes(3)));
$partial->prepare("INSERT INTO orders(user_id,order_no,subtotal,total,status,payment_status) VALUES(?,?,40,40,'processing','paid')")->execute([$userId,$refundGuardOrderNo]);
$refundGuardOrderId=(int)$partial->lastInsertId();
$partial->prepare("INSERT INTO order_items(order_id,product_id,discount_amount,product_name,quantity,unit_price) VALUES(?,?,0,'refund guard item',1,40)")->execute([$refundGuardOrderId,$retryProductId]);
[$guardCipher,$guardNonce,$guardTag,$guardHash]=inventory_encrypt('TEST-REFUND-GUARD-CODE');
$partial->prepare("INSERT INTO inventory_codes(product_id,code_ciphertext,code_nonce,code_tag,code_hash,status,reserved_order_id,reserved_until) VALUES(?,?,?,?,?,'reserved',?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))")->execute([$retryProductId,$guardCipher,$guardNonce,$guardTag,$guardHash,$refundGuardOrderId]);
$partial->prepare("INSERT INTO refund_requests(order_id,user_id,reason,status) VALUES(?,?, 'Customer requested a refund before delivery.','requested')")->execute([$refundGuardOrderId,$userId]);
$refundBlocked=false;
try { fulfill_paid_order($refundGuardOrderId); } catch (RuntimeException $e) {
    $refundBlocked=str_contains($e->getMessage(),'İade talebi incelemedeyken');
}
assert_true($refundBlocked,'Direct fulfilment must be blocked while a refund request is pending.');
$refundGuardState=$partial->prepare('SELECT status FROM orders WHERE id=?');$refundGuardState->execute([$refundGuardOrderId]);
assert_true($refundGuardState->fetchColumn()==='processing','A refund-blocked order must keep its pre-delivery status.');
$refundGuardStock=$partial->prepare('SELECT status,sold_order_id,reserved_order_id FROM inventory_codes WHERE code_hash=?');$refundGuardStock->execute([$guardHash]);$refundGuardRow=$refundGuardStock->fetch(PDO::FETCH_ASSOC);
assert_true($refundGuardRow!==false&&$refundGuardRow['status']==='reserved'&&$refundGuardRow['sold_order_id']===null&&(int)$refundGuardRow['reserved_order_id']===$refundGuardOrderId,'A refund-blocked fulfilment must leave its reserved code untouched.');
$refundGuardDelivery=$partial->prepare('SELECT COUNT(*) FROM order_deliveries WHERE order_id=?');$refundGuardDelivery->execute([$refundGuardOrderId]);
assert_true((int)$refundGuardDelivery->fetchColumn()===0,'A refund-blocked fulfilment must not create a delivery record.');

echo "MySQL integration checks passed: migrations, coupons, stock reservation, expiry release, marketplace ledger and iyzico payment fulfilment.\n";
