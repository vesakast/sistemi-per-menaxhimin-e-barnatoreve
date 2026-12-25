<?php
declare(strict_types=1);

if (PHP_SAPI!=='cli') { exit(2); }
$database=(string)(getenv('DB_NAME')?:'');
if (!preg_match('/(?:^|_)test$/i',$database)) { fwrite(STDERR,"Refusing API role test: set DB_NAME to a dedicated database ending in _test.\n"); exit(2); }
ini_set('session.save_path',sys_get_temp_dir());
require dirname(__DIR__).'/web/_functions.php';

$checks=0;
$expect=static function(bool $condition,string $name)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$name);++$checks;};
$request=static function(?int $userId,string $method='GET',string $route='/orders',bool $csrf=false)use($expect):array{
    $env=getenv();
    if(!is_array($env)){$env=[];}
    $env['HB_API_TEST_SESSION']=bin2hex(random_bytes(16));
    $env['HB_API_TEST_USER_ID']=(string)($userId??0);
    $env['HB_API_TEST_METHOD']=$method;
    $env['HB_API_TEST_ROUTE']=$route;
    $env['HB_API_TEST_CSRF']=$csrf?'YES':'NO';
    $pipes=[];
    $process=proc_open([PHP_BINARY,dirname(__FILE__).'/test-api-role-request.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__),$env);
    if(!is_resource($process)){throw new RuntimeException('Cannot start isolated API request.');}
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    if($exit!==0){throw new RuntimeException('API request process failed: '.trim((string)$stderr));}
    $json=json_decode((string)$stdout,true);
    if(!is_array($json)){throw new RuntimeException('API returned invalid JSON: '.trim((string)$stdout).' '.trim((string)$stderr));}
    return $json;
};

$suffix=bin2hex(random_bytes(5));$userIds=[];$orderIds=[];$failure=null;
try {
    $user=$pdo->prepare('INSERT INTO me_perdoruesit (emri,username,email,fjalekalimi,rooli,duhet_ndryshim_fjalekalimi) VALUES (?,?,?,?,?,?)');
    foreach([['API test admin','admin','admin'],['API test pharmacist','pharm','farmacist'],['API test courier','courier','kurier'],['API password-change guard','change','farmacist']] as [$name,$username,$role]){
        $user->execute([$name,'api-'.$username.'-'.$suffix,$username.'-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$role,$username==='change'?1:0]);
        $userIds[$username]=(int)$pdo->lastInsertId();
    }
    $tracking=generate_tracking_code($pdo);
    foreach([$userIds['courier'],null] as $courierId){
        $pdo->prepare('INSERT INTO me_porosite_online (kodi_gjurmimit,klienti,telefoni,adresa,kurier_id) VALUES (?,?,?,?,?)')->execute([$tracking,'API test customer','000','Test address',$courierId]);
        $orderIds[]=(int)$pdo->lastInsertId();
        $tracking=generate_tracking_code($pdo);
    }
    $admin=$request($userIds['admin']);$pharmacist=$request($userIds['pharm']);$courier=$request($userIds['courier']);
    $expect(($admin['success']??false)===true&&count($admin['data']??[])===2,'admin can list all test orders: '.json_encode($admin));
    $expect(isset($admin['data'][0]['total']),'admin receives financial order fields');
    $expect(($pharmacist['success']??false)===true&&count($pharmacist['data']??[])===2,'pharmacist can list orders');
    $expect(!isset($pharmacist['data'][0]['total']),'pharmacist response hides financial order fields');
    $expect(($courier['success']??false)===true&&count($courier['data']??[])===1,'courier only receives assigned test orders');
    $expect((int)$courier['data'][0]['courier_id']===$userIds['courier'],'courier result is assigned to the authenticated courier');
    $expect(($request(null)['error']??'')==='AUTHENTICATION_REQUIRED','orders endpoint rejects a missing session');
    $expect(($request($userIds['change'])['error']??'')==='PASSWORD_CHANGE_REQUIRED','API blocks accounts that must change password');
    $expect(($request($userIds['courier'],'POST','/orders',true)['error']??'')==='FORBIDDEN','courier cannot create a staff order');
    $pharmacistWrite=$request($userIds['pharm'],'POST','/orders',true);
    $expect(($pharmacistWrite['error']??'')==='UNSUPPORTED_MEDIA_TYPE','pharmacist passes role authorization before order input validation');
    echo "PASS: {$checks} authenticated API role assertions (admin, pharmacist, courier scope, financial visibility, session guard and write permissions).\n";
} catch(Throwable $exception) {
    $failure=$exception;
} finally {
    if($orderIds!==[]){$ids=implode(',',array_map('intval',$orderIds));$pdo->exec("DELETE FROM me_porosi_items WHERE porosia_id IN ({$ids})");$pdo->exec("DELETE FROM me_porosi_statuset WHERE porosia_id IN ({$ids})");$pdo->exec("DELETE FROM me_porosite_online WHERE id IN ({$ids})");}
    if($userIds!==[]){$ids=implode(',',array_map('intval',array_values($userIds)));$pdo->exec("DELETE FROM me_perdoruesit WHERE id IN ({$ids})");}
}
if($failure){fwrite(STDERR,'FAIL: '.$failure->getMessage()."\n");exit(1);}
