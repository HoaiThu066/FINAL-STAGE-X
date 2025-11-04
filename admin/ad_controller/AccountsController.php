<?php
/**
 * Controller for managing staff accounts in the admin area.
 *
 * Administrators can add new staff accounts and update existing ones.
 * Only staff and admin accounts are listed; customers are not shown
 * on this screen.  After performing an action the controller
 * redirects back to itself to avoid resubmission.
 */
namespace App\Controllers;

class AccountsController extends AdBaseController
{
    /**
     * Display and handle staff account management actions.
     */
    public function index(): void
    {
        if (!$this->ensureAdmin()) return;
        $userModel = new \App\Models\User();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            if ($action === 'staff_add') {
                $accName = trim($_POST['account_name'] ?? '');
                $email   = trim($_POST['email'] ?? '');
                $pwd     = trim($_POST['password'] ?? '');
                // Prepare an array of form values so the view can repopulate inputs on error
                $formValues = [
                    'account_name' => $accName,
                    'email'        => $email,
                    'password'     => $pwd
                ];
                $errorMsg = '';
                if ($accName && $email && $pwd) {
                    if (strlen($pwd) < 8) {
                        // Require staff passwords to be at least 8 characters.  This
                        // mirrors the policy for customer accounts and ensures
                        // strong credentials for privileged users.
                        $errorMsg = 'Mật khẩu phải có ít nhất 8 ký tự.';
                    } elseif ($userModel->findByEmail($email)) {
                        $errorMsg = 'Email đã tồn tại.';
                    } else {
                        $userModel->create($email, $pwd, $accName, 'staff', true);
                        $_SESSION['success'] = 'Đã thêm tài khoản nhân viên.';
                        // On success, redirect back to avoid form resubmission
                        $this->redirect('index.php?pg=admin-accounts');
                        return;
                    }
                } else {
                    $errorMsg = 'Vui lòng nhập đầy đủ thông tin tài khoản.';
                }
                // If there is an error, render the page without redirecting and preserve form values
                $_SESSION['error'] = $errorMsg;
                $staff = $userModel->getStaff();
                $this->renderAdmin('ad_account', [
                    'staff'      => $staff,
                    'formValues' => $formValues
                ]);
                return;
            }
            if ($action === 'staff_update') {
                $uid     = (int)($_POST['user_id'] ?? 0);
                $accName = trim($_POST['account_name'] ?? '');
                $email   = trim($_POST['email'] ?? '');
                // Default staff status to the Vietnamese "hoạt động" if not provided
                $status  = trim($_POST['status'] ?? 'hoạt động');
                if ($uid > 0 && $accName && $email) {
                    if ($userModel->updateStaff($uid, $accName, $email, $status)) {
                        $_SESSION['success'] = 'Cập nhật thành công';
                    } else {
                        $_SESSION['error'] = 'Không thể cập nhật tài khoản.';
                    }
                } else {
                    $_SESSION['error'] = 'Thiếu thông tin cập nhật.';
                }
                $this->redirect('index.php?pg=admin-accounts');
                return;
            }

            // Handle deletion of a staff account.  Only staff accounts can be
            // deleted.  The controller defers the actual deletion logic to
            // the User model which will call a stored procedure or perform
            // a direct DELETE as a fallback.  On success, a flash message
            // is set and the page is reloaded.  On failure an error
            // message is stored.
            if ($action === 'staff_delete') {
                $uid = (int)($_POST['user_id'] ?? 0);
                if ($uid > 0) {
                    if ($userModel->deleteStaff($uid)) {
                        $_SESSION['success'] = 'Đã xóa tài khoản nhân viên.';
                    } else {
                        $_SESSION['error'] = 'Không thể xóa tài khoản nhân viên.';
                    }
                } else {
                    $_SESSION['error'] = 'Thiếu thông tin xóa.';
                }
                $this->redirect('index.php?pg=admin-accounts');
                return;
            }
        }
        $staff = $userModel->getStaff();
        $this->renderAdmin('ad_account', ['staff' => $staff]);
    }
}