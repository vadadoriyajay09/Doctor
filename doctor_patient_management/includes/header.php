<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Doctor Patient Management') ?></title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="includes/favicon.ico" type="image/x-icon" >
</head>
<body>
<?php
$flash = consume_flash();
if ($flash):
    echo '<div class="container-fluid pt-3"><div class="alert alert-' . e($flash['type']) . ' mb-0">' . e($flash['message']) . '</div></div>';
endif;
?>
<div class="app-shell">
    <?php
    $currentPage = basename($_SERVER['PHP_SELF']);
    if (is_super_admin_logged_in()) {
        include __DIR__ . '/admin_sidebar.php';
    } elseif (is_logged_in()) {
        include __DIR__ . '/sidebar.php';
    }
    ?>

    <main class="main-content">
        <header class="topbar">
            
            <div>
                
                <div class="eyebrow">Doctor Patient Management</div>
                <h1><?= e($pageTitle ?? 'Dashboard') ?></h1>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-outline-secondary btn-sm" href="change_password.php">Change Password</a>
                <?php if (is_super_admin_logged_in()): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="admin_logout.php">Logout</a>
                <?php elseif (is_logged_in()): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="logout.php">Logout</a>
                <?php endif; ?>
                <button class="btn btn-soft" type="button" id="themeToggle" aria-label="Toggle theme"><i class="fa-solid fa-moon"></i></button>
                
            </div>
        </header>

        
