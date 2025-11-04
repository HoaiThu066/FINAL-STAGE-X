<?php
namespace App\Controllers;

use App\Models\UserDetail;

/**
 * ProfileController handles viewing and editing the user's detailed
 * information (full name, date of birth, address and phone).  Accessible to
 * both customers and administrators via the profile page.
 */
class ProfileController extends BaseController
{
    public function index(): void
    {
        // Require login for both customers and admins
        if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
            $_SESSION['error'] = 'Bạn cần đăng nhập để xem hồ sơ của mình.';
            $this->redirect('index.php?pg=login');
            return;
        }
        $user = $_SESSION['user'];
        $userId = (int)($user['user_id'] ?? 0);
        $detailModel = new UserDetail();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Read and sanitise posted values.  Address and phone are optional.
            $fullName = trim($_POST['full_name'] ?? '');
            $dob      = trim($_POST['date_of_birth'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $phone    = trim($_POST['phone'] ?? '');
            // Convert empty strings to null to avoid storing blanks
            $dob     = $dob     !== '' ? $dob     : null;
            $fullName= $fullName!== '' ? $fullName: null;
            $address = $address !== '' ? $address : null;
            $phone   = $phone   !== '' ? $phone   : null;
            if ($detailModel->save($userId, $fullName, $dob, $address, $phone)) {
                $_SESSION['success'] = 'Cập nhật thành công';
            } else {
                $_SESSION['error'] = 'Không thể cập nhật thông tin hồ sơ.';
            }
            $this->redirect('index.php?pg=profile');
            return;
        }
        $details = $detailModel->find($userId);
        // If an administrator accidentally accesses the customer profile route, redirect them to the admin portal
        if (!empty($user['user_type']) && ($user['user_type'] === 'admin' || $user['user_type'] === 'staff')) {
            $this->redirect('../admin/index.php?pg=admin-profile');
            return;
        }
        // Render the customer profile view
        $this->render('profile', [
            'details' => $details,
            'user'    => $user
        ]);
    }

    /**
     * Allow a logged in user to reset their own password directly from the
     * profile page.  This action bypasses the OTP verification step used
     * by the "Quên mật khẩu" workflow because the user is already
     * authenticated.  Users must enter a new password and confirm it.
     */
    public function resetPassword(): void
    {
        // Ensure the user is logged in; only authenticated users can change
        // their password via this route.  If not logged in, redirect to login.
        if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
            $_SESSION['error'] = 'Bạn cần đăng nhập để thay đổi mật khẩu.';
            $this->redirect('index.php?pg=login');
            return;
        }
        $user = $_SESSION['user'];
        $userId = (int)($user['user_id'] ?? 0);
        $userModel = new \App\Models\User();
        $error = '';
        // Handle POST: update password if valid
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
                    $this->redirect('index.php?pg=profile');
                    return;
                } else {
                    $error = 'Không thể cập nhật mật khẩu.';
                }
            }
        }
        // Render the reset password form.  No OTP or email stage is required.
        $this->render('profile_reset_password', [
            'error' => $error
        ]);
    }
}