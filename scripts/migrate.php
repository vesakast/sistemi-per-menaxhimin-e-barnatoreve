<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }
require_once dirname(__DIR__) . '/db.php';
$pdo->exec("CREATE TABLE IF NOT EXISTS me_schema_migrations (version varchar(100) NOT NULL PRIMARY KEY, applied_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$migrations=[
    '004_intelligence_center.sql'=>"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_batch_recalls'",
    '005_admin_notifications.sql'=>"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_admin_njoftimet'",
    '006_user_sessions.sql'=>"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_user_sessions'",
    '007_delivery_calendar.sql'=>"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_kalendar_lock'",
    '008_professor_review.sql'=>null,
];
foreach($migrations as $file=>$readinessSql) {
    $version=basename($file,'.sql');$applied=$pdo->prepare('SELECT 1 FROM me_schema_migrations WHERE version=?');$applied->execute([$version]);if($applied->fetchColumn()){echo "SKIP {$version}: already recorded\n";continue;}
    $path=dirname(__DIR__).'/database/migrations/'.$file;if(!is_file($path)){throw new RuntimeException("Missing migration {$file}");}
    $ready=false;
    if($readinessSql!==null){$ready=(int)$pdo->query($readinessSql)->fetchColumn()===1;}
    if($file==='008_professor_review.sql'){$checks=["SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_klientet' AND COLUMN_NAME='email_verifikuar'","SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_klient_linket_sigurise'","SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_stoku_levizjet' AND COLUMN_NAME='shenim'","SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_porosi_batch_konfirmimet'","SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_porosite_online' AND COLUMN_NAME IN ('statusi_pageses','fatura_nr')","SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_pagesa_regjistri'","SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_supply_order_items' AND COLUMN_NAME='received_quantity'","SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_tracking_rate_limits'","SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_customer_recall_notices'"];$ready=true;foreach($checks as $index=>$sql){$expected=$index===4?2:1;if((int)$pdo->query($sql)->fetchColumn()!==$expected){$ready=false;break;}}}
    if($ready){$pdo->prepare('INSERT INTO me_schema_migrations(version) VALUES (?)')->execute([$version]);echo "SKIP {$version}: required structures already exist\n";continue;}
    if($file==='008_professor_review.sql'){$pre=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='me_klientet' AND COLUMN_NAME='email_verifikuar'")->fetchColumn();if((int)$pre>0){throw new RuntimeException('Migration 008 is partly present. Back up and inspect the database before continuing.');}}
    echo "APPLY {$version}\n";$sql=file_get_contents($path);if($sql===false){throw new RuntimeException("Cannot read {$file}");}$pdo->exec($sql);$pdo->prepare('INSERT INTO me_schema_migrations(version) VALUES (?)')->execute([$version]);
}
echo "Database migrations complete.\n";
