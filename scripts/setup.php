<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only.');}
require_once dirname(__DIR__).'/db.php';
$tables=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchColumn();
if($tables>0){fwrite(STDERR,"Refusing initial setup: database already has {$tables} tables. Use php scripts/migrate.php after a backup.\n");exit(2);}
$schema=file_get_contents(dirname(__DIR__).'/database/schema.sql');if($schema===false){throw new RuntimeException('Cannot read database/schema.sql');}
echo "Installing base schema into the empty configured database.\n";$pdo->exec($schema);
require __DIR__.'/migrate.php';
if(getenv('HB_SEED_DEMO')==='YES'){require __DIR__.'/seed_demo.php';}
echo "HerbaBloom setup complete. Create the first staff admin with scripts/create_initial_admin.php.\n";
