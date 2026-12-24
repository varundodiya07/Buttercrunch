<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
chdir(__DIR__);
const STORE='C:/xampp/htdocs/buttercrunch';
$test=in_array('--local-test',$argv,true);
$children=[];
$dir=rtrim(sys_get_temp_dir(),'\\/').'/BC-preview-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700)||!mkdir($dir.'/empty',0700)){fwrite(STDERR,"Cannot create a private temporary folder.\n");exit(1);}
$marker=__DIR__.'/Phone-Link.html';
$mine=false;
register_shutdown_function(function() use (&$children,$dir,$marker,&$mine){
    foreach(array_reverse($children) as $proc){
        if(!is_resource($proc))continue;
        if(proc_get_status($proc)['running'])proc_terminate($proc);
        proc_close($proc);
    }
    if($mine && is_file($marker))@unlink($marker);
    foreach(scandir($dir) as $name){
        if(in_array($name,['web.log','cloud.log','access.json','run.log'],true)||preg_match('/^sess_[a-zA-Z0-9,-]+$/D',$name))@unlink($dir.'/'.$name);
    }
    @rmdir($dir.'/empty');@rmdir($dir);
});
function launchChild(array $cmd,string $log){
    global $children;
    $p=proc_open($cmd,[0=>['file','NUL','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,__DIR__,null,['bypass_shell'=>true]);
    if(!is_resource($p))throw new RuntimeException('Unable to launch a preview process.');
    $children[]=$p;
    return $p;
}
function checkPage(string $path,bool $grant=true,string $post=''): array {
    global $access,$port;
    $head=['Host: '.$access['host'],'Connection: close'];
    if($grant)$head[]='Cookie: __Host-bcpreview='.$access['key'];
    if($post!=='')$head[]='Content-Type: application/x-www-form-urlencoded';
    $ctx=stream_context_create(['http'=>['method'=>$post===''?'GET':'POST','header'=>implode("\r\n",$head),'content'=>$post,'timeout'=>12,'ignore_errors'=>true,'follow_location'=>0]]);
    $html=@file_get_contents("http://127.0.0.1:$port".$path,false,$ctx);
    return [(int)substr($http_response_header[0]??'',9,3),(string)$html,$http_response_header??[]];
}
function verifyLocal():void{
    global $access;
    [$code,$body]=checkPage('/buttercrunch/',false);
    if($code!==200 || !str_contains($body,'_preview_pin')) throw new RuntimeException('Phone lock did not load.');
    [$code,,$headers]=checkPage('/buttercrunch/',false,'_preview_pin='.$access['pin']);
    if($code!==303 || !str_contains(implode(' ',$headers),'__Host-bcpreview='.$access['key']))throw new RuntimeException('Phone lock failed.');
    [$code,$body]=checkPage('/buttercrunch/');
    if($code!==200 || !str_contains($body,'ButterCrunch')||strlen($body)<5000||str_contains($body,'_preview_pin'))throw new RuntimeException("Store startup failed (HTTP $code). Start MySQL in XAMPP and check your local store.");
    foreach(['/','/phpmyadmin/','/buttercrunch/config/database.php','/buttercrunch/backups/','/buttercrunch/includes/functions.php','/buttercrunch/admin/fix-admin.php','/buttercrunch/upi.php','/buttercrunch/assets/css/buttercrunch.css','/buttercrunch/admin/login.php'] as $i=>$path){
        [$status]=checkPage($path);
        if($status!==[302,404,404,404,404,404,403,200,200][$i])throw new RuntimeException("Local routing check $i failed (HTTP $status).");
    }
    if(checkPage('/buttercrunch/checkout.php',true,'payment_method=UPI')[0]!==403)throw new RuntimeException('Checkout test failed.');
}
try {
    echo "ButterCrunch | private phone preview\n\n";
    if(!is_file(STORE.'/index.php')||!is_file(STORE.'/config/config.php'))throw new RuntimeException('Project not found at C:\xampp\htdocs\buttercrunch.');
    $cf='';
    foreach(['C:/Program Files (x86)/cloudflared/cloudflared.exe','C:/Program Files/cloudflared/cloudflared.exe'] as $f)if(is_file($f)){$cf=$f;break;}
    if(!$cf)throw new RuntimeException('Cloudflared installation was not found.');
    $sock=stream_socket_server('tcp://127.0.0.1:0',$errno,$err);
    if(!$sock)throw new RuntimeException('Unable to allocate a local preview port.');
    $port=(int)explode(':',stream_socket_get_name($sock,false))[1];
    fclose($sock);
    $access=['host'=>'bc-preview.invalid','key'=>bin2hex(random_bytes(32)),'pin'=>sprintf('%05d%05d',random_int(0,99999),random_int(0,99999))];
    file_put_contents($dir.'/access.json',json_encode($access),LOCK_EX);
    putenv('BUTTER_PREVIEW_TMP='.$dir);
    $web=launchChild([PHP_BINARY,'-d','display_errors=0','-d','log_errors=1','-d','error_log='.$dir.'/run.log','-d','session.save_path='.$dir,'-d','session.use_only_cookies=1','-S','127.0.0.1:'.$port,'-t',$dir.'/empty',__DIR__.'/router.php'],$dir.'/web.log');
    for($i=0;$i<70;$i++){
        if(!proc_get_status($web)['running'])throw new RuntimeException('The PHP preview server could not start.');
        $ok=@fsockopen('127.0.0.1',$port,$errno,$err,0.15);
        if($ok){fclose($ok);break;}
        usleep(100000);
    }
    verifyLocal();
    echo "Local site, phone lock, restricted routes and assets passed.\n";
    if($test){echo "Offline test complete. No tunnel requested.\n";exit(0);}
    $lock=fopen(__DIR__.'/preview.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another preview is already running. Check that window.');
    echo "Requesting a temporary Cloudflare address...\n";
    $tunnel=launchChild([$cf,'tunnel','--no-autoupdate','--url','http://127.0.0.1:'.$port],$dir.'/cloud.log');
    $public='';
    for($i=0;$i<180;$i++){
        usleep(500000);
        $log=(string)@file_get_contents($dir.'/cloud.log');
        if(!proc_get_status($tunnel)['running'])break;
        if(preg_match('~https://[a-z0-9-]+\.trycloudflare\.com\b~i',$log,$m) && stripos($log,'Registered tunnel connection')!==false){$public=$m[0];break;}
    }
    if($public===''){
        if(str_contains($log,'access permissions'))throw new RuntimeException('Network access to Cloudflare was denied. Check the network policy with the device owner.');
        throw new RuntimeException('Cloudflare did not confirm a connection. Check internet access and retry.');
    }
    $access['host']=parse_url($public,PHP_URL_HOST);
    file_put_contents($dir.'/access.json',json_encode($access),LOCK_EX);
    $url=$public.'/buttercrunch/';
    echo "\nPhone link: $url\nPreview code: ".$access['pin']."\n\n";
    $qr=STORE.'/assets/bcup/qr.js';
    if(is_file($qr)){
        $html='<!doctype html><html lang="en"><meta charset="utf-8"><title>ButterCrunch | Phone link</title><style>body{font:18px system-ui;text-align:center;background:#fff9ef;color:#462d20;margin:6vh auto}#qr{max-width:340px;margin:auto}a{color:#794324}</style><h1>ButterCrunch</h1><p>Scan this QR code, then enter the 10 digits from the PC window.</p><div id="qr"></div><a href="'.$url.'">'.$url.'</a><p>Keep the preview window open. Close the preview when finished.</p><script src="file:///C:/xampp/htdocs/buttercrunch/assets/bcup/qr.js"></script><script>const q=qrcode(0,"M");q.addData("'.$url.'","Byte");q.make();document.querySelector("#qr").innerHTML=q.createSvgTag({cellSize:6,margin:24,scalable:true})</script></html>';
        if(file_put_contents($marker,$html)!==false){
            $mine=true;
            echo "Open Phone-Link.html in this folder for the QR code.\n";
        }
    }
    echo "Keep this PC awake and MySQL running. Do not share your code publicly.\nType STOP and press Enter when finished.\n";
    while(($s=fgets(STDIN))!==false && strtoupper(trim($s))!=='STOP'){
        if(!proc_get_status($web)['running']||!proc_get_status($tunnel)['running'])throw new RuntimeException('Preview ended. Restart the launcher.');
        echo "Type STOP to end the preview.\n";
    }
    echo "Closing preview...\n";
} catch(Throwable $e) {
    fwrite(STDERR,($e instanceof RuntimeException ? $e->getMessage() : 'The preview could not start. Check your PHP setup.')."\n");
    exit(1);
}
