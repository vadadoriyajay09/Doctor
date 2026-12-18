<?php
// Frame for pages used without a staff login (patient login, booking, password reset).
// Same look as login.php. Set $pageTitle, and $publicHospital to show a clinic's logo, name and tagline.
header('Referrer-Policy: no-referrer');
$flash = consume_flash();
$publicHospital = $publicHospital ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="assets/images/favicon.ico" type="image/x-icon">
</head>
<body class="login-body public-body">
<section class="login-panel" style="max-width:1390px;width:92%;min-height:90vh;">
    <div class="login-art" style="display:flex;flex-direction:column;justify-content:space-between;align-items:center;text-align:center;">
        <div style="flex:1;display:flex;align-items:center;justify-content:center;width:100%;padding:12px 0;">
            <?php if (!empty($publicHospital['logo_path'])): ?>
                <img src="<?= e($publicHospital['logo_path']) ?>" alt="<?= e($publicHospital['name']) ?>" style="max-width:100%;max-height:55vh;width:auto;height:auto;object-fit:contain;border-radius:12px;">
            <?php else: ?>
                <i class="fa-solid fa-heart-pulse"></i>
            <?php endif; ?>
        </div>
        <div style="width:100%;text-align:center;margin-top:auto;">
            <h1><?= e($publicHospital['name'] ?? 'Medi Patient') ?></h1>
            <p class="mb-0" style="text-align:center;margin:0 auto;"><?= e(!empty($publicHospital['tagline']) ? $publicHospital['tagline'] : 'The modern workspace for seamless patient care.') ?></p>
        </div>
    </div>
    <main class="login-card">
        <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
