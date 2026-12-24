<?php
if(!isset($upConfig))exit;
$upAllowed=$upConfig['channel']==='manual'||($upConfig['channel']==='auto'&&upReady());
$upSelected=(($_POST['payment_method']??'')==='UPI' && $upAllowed) || !$upConfig['cod_enabled'];
?>
<div class="bc-panel" id="upChoice">
<h4 class="mb-3">4. Payment method</h4>
<input type="hidden" name="up_revision" value="<?=(int)$upConfig['revision']?>">
<?php if($upAllowed):?>
<label class="border p-3 rounded-4 d-block mb-2"><input type="radio" required name="payment_method" value="UPI" <?=$upSelected?'checked':''?> onchange="switchDelivery()"> <strong>UPI · Pay by QR</strong>
<small class="d-block">Place your order, then scan its QR for the exact total. <?=$upConfig['channel']==='manual'?'Submit your UTR for bank review.':'Payment is verified with the merchant.'?></small></label>
<?php endif?>
<?php if($upConfig['cod_enabled']):?>
<label class="border p-3 rounded-4 d-block"><input type="radio" required name="payment_method" value="COD" <?=!$upSelected?'checked':''?> onchange="switchDelivery()"> <strong>Cash on delivery</strong><small class="d-block">Pay when your order arrives. Area limits apply.</small></label>
<?php elseif(!$upAllowed):?><p role="alert">Payments temporarily unavailable. Please contact the store.</p><?php endif?>
</div>
