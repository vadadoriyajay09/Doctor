<?php
require_once 'db.php';
require_login();

$hospitalId = current_hospital_id();
$userId = (int) $_SESSION['user_id'];
$errors = [];

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? AND hospital_id = ? LIMIT 1');
$stmt->execute([$userId, $hospitalId]);
$me = $stmt->fetch();

if (!$me) {
    redirect('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim(post('name'));
    $mobile = trim(post('mobile'));
    $email = trim(post('email'));

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($mobile !== '' && !normalize_mobile($mobile)) {
        $errors[] = 'Enter a valid 10-digit mobile number.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    $profileImage = $me['profile_image'] ?? null;
    if (!empty($_FILES['profile_image']['name'])) {
        $file = $_FILES['profile_image'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Failed to upload profile photo.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Profile photo must be under 2 MB.';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $errors[] = 'Only JPG, PNG, or WEBP images are allowed.';
            } else {
                $dir = __DIR__ . '/uploads/profiles';
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $filename = 'user_' . $userId . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
                    $profileImage = 'uploads/profiles/' . $filename;
                } else {
                    $errors[] = 'Could not save uploaded photo.';
                }
            }
        }
    }

    if (!$errors) {
        $hasEmailCol = array_key_exists('email', $me);
        if ($hasEmailCol) {
            $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, mobile = ?, profile_image = ? WHERE id = ? AND hospital_id = ?');
            $upd->execute([clip($name, 120), $email !== '' ? clip($email, 120) : null, $mobile !== '' ? clip($mobile, 25) : null, $profileImage, $userId, $hospitalId]);
        } else {
            $upd = $pdo->prepare('UPDATE users SET full_name = ?, mobile = ?, profile_image = ? WHERE id = ? AND hospital_id = ?');
            $upd->execute([clip($name, 120), $mobile !== '' ? clip($mobile, 25) : null, $profileImage, $userId, $hospitalId]);
        }
        $_SESSION['full_name'] = $name;
        flash('success', 'Your profile has been updated.');
        redirect('profile.php');
    }
}

$pageTitle = 'My Profile';
include 'includes/header.php';
?>
<?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <form method="post" enctype="multipart/form-data" class="unified-card" style="padding: 24px;">
            <?= csrf_field() ?>
            <h2 class="h5 mb-3">My Profile</h2>

            <div class="d-flex align-items-center gap-3 mb-4">
                <?php if (!empty($me['profile_image'])): ?>
                    <img src="<?= e($me['profile_image']) ?>" alt="Profile" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid #e2e8f0;">
                <?php else: ?>
                    <div style="width:72px;height:72px;border-radius:50%;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:24px;color:#475569;">
                        <?= e(strtoupper(substr($me['full_name'] ?? $me['username'] ?? 'U', 0, 1))) ?>
                    </div>
                <?php endif; ?>
                <div>
                    <label class="form-label mb-1">Profile Photo</label>
                    <input type="file" name="profile_image" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input type="text" name="name" class="form-control" value="<?= e($me['full_name'] ?? '') ?>" required>
            </div>

            <?php if (array_key_exists('email', $me)): ?>
            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" name="email" class="form-control" value="<?= e($me['email'] ?? '') ?>">
            </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label">Mobile Number</label>
                <input type="text" name="mobile" class="form-control" value="<?= e($me['mobile'] ?? '') ?>" placeholder="10-digit mobile number">
            </div>

            <div class="mb-3">
                <label class="form-label">Role</label>
                <input type="text" class="form-control" value="<?= e(ucfirst($me['role'] ?? 'staff')) ?>" disabled>
            </div>

            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
