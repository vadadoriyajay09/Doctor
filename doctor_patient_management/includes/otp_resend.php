<?php
// "Resend OTP" form with a countdown. Expects $resendAction (value of the action field).
?>
<form method="post" class="mt-3">
    <?= csrf_field() ?>
    <button class="btn btn-outline-primary w-100" type="submit" id="resendOtp" name="action" value="<?= e($resendAction) ?>">Resend OTP</button>
</form>
<script>
(function () {
    var button = document.getElementById('resendOtp');
    var left = <?= max(0, (int) config('otp_resend_seconds', 60) - (time() - ($_SESSION['otp_time'] ?? 0))) ?>;
    button.disabled = true;
    (function tick() {
        if (left <= 0) { button.disabled = false; button.textContent = 'Resend OTP'; return; }
        button.textContent = 'Resend OTP in ' + left + 's';
        left--;
        setTimeout(tick, 1000);
    })();
})();
</script>
