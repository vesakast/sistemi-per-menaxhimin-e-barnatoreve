<?php
declare(strict_types=1);

ini_set('session.save_path', sys_get_temp_dir());
session_name('herbabloom_session');
$sessionId=(string)(getenv('HB_API_TEST_SESSION')?:'');
if ($sessionId==='') { exit(2); }
session_id($sessionId);
session_start();
$userId=(int)(getenv('HB_API_TEST_USER_ID')?:0);
if ($userId>0) { $_SESSION['user_id']=$userId; }
if (getenv('HB_API_TEST_CSRF')==='YES') {
    $_SESSION['_csrf_token']='test-csrf-token';
    $_POST['_csrf_token']='test-csrf-token';
    $_SERVER['HTTP_X_CSRF_TOKEN']='test-csrf-token';
}
$_SERVER['REQUEST_METHOD']=(string)(getenv('HB_API_TEST_METHOD')?:'GET');
$_SERVER['REQUEST_URI']='/api/index.php?route='.rawurlencode((string)(getenv('HB_API_TEST_ROUTE')?:'/orders'));
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_GET['route']=(string)(getenv('HB_API_TEST_ROUTE')?:'/orders');
require dirname(__DIR__).'/api/index.php';
