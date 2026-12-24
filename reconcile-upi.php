<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
chdir(__DIR__);
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['SCRIPT_NAME']='/buttercrunch/reconcile-upi.php';
$_SERVER['REQUEST_METHOD']='GET';
require __DIR__.'/config/config.php';
require_once __DIR__.'/includes/bcup.php';
require_once __DIR__.'/includes/bcup-provider.php';
if(!upReady()){echo "No live UPI API configured.\n";exit(2);}
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
$ids=upQ("SELECT order_id FROM bc_upi_intents WHERE channel='auto' AND qr_id IS NOT NULL AND received_ref IS NULL AND close_at>? AND last_checked<? ORDER BY last_checked LIMIT 40",[time()-86400,time()-30])->fetchAll(PDO::FETCH_COLUMN);
$fail=0;
foreach($ids as $id){
    try{upPoll((int)$id,null);}
    catch(Throwable $e){$fail++;fwrite(STDERR,"Payment check unavailable for order ".(int)$id."\n");}
}
echo count($ids)." checked, $fail errors.\n";
exit($fail?1:0);
