<?php
/**
 * Controller for managing the administrator's own profile.
 *
 * This controller mirrors the public ProfileController but uses
 * the admin layout.  Administrators can view and update their
 * personal details including full name, date of birth and city.
 */
namespace App\Controllers;

class ProfileAdminController extends AdBaseController
{
    /**
     * Display and handle the admin's profile form.
     */
    public function index(): void
    {
        if (!$this->ensureAdmin()) {
            return;
        }
        $user = $_SESSION['user'];
        $userId = (int)($user['user_id'] ?? 0);
        $detailModel = new \App\Models\UserDetail();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $fullName = trim($_POST['full_name'] ?? '');
            $dob      = trim($_POST['date_of_birth'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            $dob      = $dob      !== '' ? $dob      : null;
            $fullName = $fullName !== '' ? $fullName : null;
            $address  = $address  !== '' ? $address  : null;
            $phone    = $phone    !== '' ? $phone    : null;
            if ($detailModel->save($userId, $fullName, $dob, $address, $phone)) {
                $_SESSION['success'] = 'Đã cập nhật thông tin hồ sơ.';
            } else {
                $_SESSION['error'] = 'Không thể cập nhật thông tin hồ sơ.';
            }
            $this->redirect('index.php?pg=admin-profile');
            return;
        }
        $details = $detailModel->find($userId);
        $this->renderAdmin('profile_admin', [
            'details' => $details,
            'user'    => $user
        ]);
    }

    /**
     * Allow an administrator or staff member to reset their password from
     * within the admin profile page.  This behaves similarly to the
     * customer profile reset but uses the admin layout and redirects
     * back to the admin profile on success.
     */
    public function resetPassword(): void
    {
        if (!$this->ensureAdmin()) {
            return;
        }
        $user = $_SESSION['user'];
        $userId = (int)($user['user_id'] ?? 0);
        $userModel = new \App\Models\User();
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $pwd1 = trim($_POST['password'] ?? '');
            $pwd2 = trim($_POST['confirm_password'] ?? '');
            if (!$pwd1 || !$pwd2) {
                $error = 'Vui lòng nhập mật khẩu mới và xác nhận mật khẩu.';
            } elseif (strlen($pwd1) < 8) {
                $error = 'Mật khẩu phải có ít nhất 8 ký tự.';
            } elseif ($pwd1 !== $pwd2) {
                $error = 'Mật khẩu xác nhận không khớp.';
            } else {
                if ($userModel->updatePassword($userId, $pwd1)) {
                    $_SESSION['success'] = 'Đổi mật khẩu thành công.';
                    $this->redirect('index.php?pg=admin-profile');
                    return;
                } else {
                    $error = 'Không thể cập nhật mật khẩu.';
                }
            }
        }
        // Render using the admin layout
        $this->renderAdmin('profile_reset_password', [
            'error' => $error
        ]);
    }
}