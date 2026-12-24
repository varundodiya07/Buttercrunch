<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server') {http_response_code(404);exit;}
function bcStopPreview(int $status, string $message='Not found.'): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: SAMEORIGIN');
$runDir = getenv('BUTTER_PREVIEW_TMP');
$folder = realpath('C:/xampp/htdocs/buttercrunch');
if (!$folder || !$runDir || !is_file($runDir.'/access.json')) bcStopPreview(404);
$gate=json_decode((string)file_get_contents($runDir.'/access.json'),true);
if(!is_array($gate) || empty($gate['host']) || empty($gate['key']) || !hash_equals($gate['host'],strtolower($_SERVER['HTTP_HOST']??'')))bcStopPreview(404);
$uri=explode('?',$_SERVER['REQUEST_URI']??'',2)[0];
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST','HEAD'],true))bcStopPreview(405);
if($uri==='/' || $uri==='/buttercrunch'){header('Location: /buttercrunch/',true,302);exit;}
if(!str_starts_with($uri,'/buttercrunch/'))bcStopPreview(404);
$rel=rawurldecode(substr($uri,strlen('/buttercrunch/')));
if($rel==='')$rel='index.php';
if($rel==='admin/')$rel='admin/index.php';
if($rel==='admin'){header('Location: /buttercrunch/admin/',true,302);exit;}
if(!preg_match('~^(?!\.)(?!.*(?:/\.\.|/\.|//))[A-Za-z0-9_ ()/.-]+$~D',$rel)||str_contains($rel,'..'))bcStopPreview(404);
$isPage=(bool)preg_match('~^(?:admin/)?[a-zA-Z0-9_-]+\.php$~D',$rel);
$types=['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','svg'=>'image/svg+xml','mp4'=>'video/mp4','woff'=>'font/woff','woff2'=>'font/woff2','webm'=>'video/webm','ico'=>'image/x-icon','webmanifest'=>'application/manifest+json','html'=>'text/html'];
$ext=strtolower(pathinfo($rel,PATHINFO_EXTENSION));
$isAsset=(isset($types[$ext]) && (str_starts_with($rel,'assets/') || (str_starts_with($rel,'uploads/')&&in_array($ext,['jpg','jpeg','webp','png','gif','mp4','webm'],true)) || preg_match('~^admin/[\w-]+\.(css|js)$~D',$rel) || in_array($rel,['offline.html','manifest.webmanifest'],true)));
if((!$isPage&&!$isAsset)||in_array(strtolower($rel),['admin/fix-admin.php','admin/shell.php','reconcile-upi.php','bc-check.php'],true))bcStopPreview(404);
$file=realpath($folder.'/'.$rel);
if(!$file || !is_file($file) || !str_starts_with($file,$folder.DIRECTORY_SEPARATOR) || str_replace('\\','/',substr($file,strlen($folder)+1))!==$rel)bcStopPreview(404);
if($uri==='/buttercrunch/index.php' || $uri==='/buttercrunch/'){
    if($method==='POST' && isset($_POST['_preview_pin'])){
        if(is_string($_POST['_preview_pin']) && hash_equals($gate['pin'],trim($_POST['_preview_pin']))){
            setcookie('__Host-bcpreview',$gate['key'],['path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
            header('Location: /buttercrunch/',true,303);exit;
        }
        usleep(300000);
        $wrong=true;
    }
}
if(!is_string($_COOKIE['__Host-bcpreview']??null) || !hash_equals($gate['key'],$_COOKIE['__Host-bcpreview'])){
    $msg=isset($wrong)?'<p>Check the code on the PC and try again.</p>':'';
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ButterCrunch preview</title><style>body{background:#fff8ea;color:#412416;font:17px/1.5 system-ui;padding:8vh 18px}main{margin:auto;max-width:385px}h1{font: bold 38px Georgia;letter-spacing:-1px}input,button{box-sizing:border-box;width:100%;font:inherit;padding:14px;margin:8px 0;border-radius:12px;border:1px solid #c3a384}button{background:#542d19;color:#fff;border:0;font-weight:650}input{text-align:center;letter-spacing:.2em}small{color:#875a2b;font-weight:700}</style><main><small>PRIVATE PREVIEW</small><h1>ButterCrunch</h1>'.$msg.'<form method="post" action="/buttercrunch/"><label>Enter the 10-digit code shown on your PC<input type="password" name="_preview_pin" inputmode="numeric" minlength="10" maxlength="10" required pattern="[0-9]{10}" autocomplete="off"></label><button>Open store</button></form></main></html>';exit;
}
if ($isAsset) {
    header('Content-Type: '.$types[$ext]);
    header('Content-Length: '.filesize($file));
    if($method!=='HEAD') readfile($file);
    exit;
}
if(in_array($rel,['upi.php','admin/upi.php','admin/payments.php','forgot-password.php'],true) || ($rel==='checkout.php'&&$method==='POST'&&!isset($_POST['preview_delivery'])))bcStopPreview(403,'Payments, order placement and password reset are unavailable in the mobile preview.');
if($method==='POST' && str_starts_with($rel,'admin/') && !in_array($rel,['admin/login.php','admin/logout.php'],true))bcStopPreview(403,'Admin changes are locked in the mobile preview.');
$_SERVER['HTTPS']='on';
$_SERVER['REQUEST_SCHEME']='https';
$_SERVER['SERVER_PORT']=443;
$_SERVER['SCRIPT_FILENAME']=$file;
$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/buttercrunch/'.$rel;
$_SERVER['DOCUMENT_ROOT']=dirname($folder);
putenv('BC_BASE_URL=https://'.$gate['host'].'/buttercrunch');
unset($gate,$runDir,$uri,$rel,$isAsset,$isPage,$ext,$types,$method,$folder);
chdir(dirname($file));
require $file;
