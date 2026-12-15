<?php
require_once 'db.php';
require_login();
$pageTitle = 'Change Password';

if (isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? AND hospital_id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id'], current_hospital_id()]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($currentPassword, (string) $user['password'])) {
            flash('danger', 'Current password is incorrect.');
    }
    else{
        if ($newPassword !== $confirmPassword) {
            flash('danger', 'New password and confirmation do not match.');
        } 
        else {
            if (strlen($newPassword) < 8) {
                flash('danger', 'New password must be at least 8 characters long.');
            } else {
                $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updateStmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ? AND hospital_id = ?');
                $updateStmt->execute([$newPasswordHash, $_SESSION['user_id'], current_hospital_id()]);
                flash('success', 'Password changed successfully.');
            }
        }
    }
}



include 'includes/header.php';

?>
<style>
    .password-container {
        position: relative;
    }
    .password-container input {
            width: 100%;
            padding: 10px 40px 10px 10px;
        }
    .password-container i {
        position: absolute;
        top: 70%;
        right: 10px;
        transform: translateY(-50%);
        cursor: pointer;
        color: #6c757d;
        
    }
    
</style>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('current_password');

        togglePassword.addEventListener('click', function () {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });

        const toggleNewPassword = document.getElementById('toggleNewPassword');
        const newPasswordInput = document.getElementById('new_password');

        toggleNewPassword.addEventListener('click', function () {
            const type = newPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            newPasswordInput.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });

        const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
        const confirmPasswordInput = document.getElementById('confirm_password');

        toggleConfirmPassword.addEventListener('click', function () {
            const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            confirmPasswordInput.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });

        checkconfirmPassword = function() {
            const newPassword = newPasswordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            document.getElementById('confirm_password').onchange = checkconfirmPassword;
            if (confirmPassword && newPassword !== confirmPassword) {
                confirmPasswordInput.setCustomValidity("Passwords do not match.");
            } else {
                confirmPasswordInput.setCustomValidity("");
            }
        };

    });


</script>

<div class="panel">
    <h2 class="mb-4">Change Password</h2>
    <form method="post" ><?= csrf_field() ?>
        <div class="mb-3 password-container">
            <label for="current_password" class="form-label">Current Password</label>
            <input type="password" class="form-control" id="current_password" name="current_password" required placeholder="Enter current password" >
            <i class="fa-solid fa-eye" id="togglePassword"></i>
        </div>
        <div class="mb-3 password-container">
            <label for="new_password" class="form-label">New Password</label>
            <input type="password" class="form-control" id="new_password" name="new_password" required placeholder="At least 8 characters">
            <i class="fa-solid fa-eye" id="toggleNewPassword"></i>
        </div>
        <div class="mb-3 password-container">
            <label for="confirm_password" class="form-label">Confirm New Password</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required placeholder="Re-enter new password">
            <i class="fa-solid fa-eye" id="toggleConfirmPassword"></i>
        </div>
        <button type="submit" class="btn btn-primary" name="change_password">Change Password</button>
    </form>
</div>


<?php include 'includes/footer.php';  ?>