<?php
namespace App\Controllers;

use App\Models\Booking;

/**
 * Show list of bookings for the current customer.
 */
class BookingsController extends BaseController
{
    public function index(): void
    {
        // Require logged-in user stored as array
        if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
            // Store a message and redirect to the home page; users can open
            // the login modal from there.  The dedicated login page has
            // been removed.
            $_SESSION['error'] = 'Bạn cần đăng nhập để xem vé.';
            $this->redirect('index.php');
            return;
        }
        $user = $_SESSION['user'];
        $bookingModel = new Booking();
        // Administrators should view the admin dashboard instead
        if (($user['user_type'] ?? '') === 'admin') {
            // Redirect administrators (including legacy staff) to the separate admin portal
            $this->redirect('../admin/index.php?pg=admin-index');
            return;
        }
        $userId = (int)($user['user_id'] ?? 0);
        // Retrieve detailed bookings including seats
        $allBookings = $bookingModel->forUserDetailed($userId);
        // Create a payment model to fetch payment status for each booking
        $paymentModel = new \App\Models\Payment();
        $paidBookings = [];
        foreach ($allBookings as $b) {
            $payment = $paymentModel->findByBooking((int)$b['booking_id']);
            // Only include bookings with a successful payment (status = 'Thành công')
            if ($payment && ($payment['status'] ?? '') === 'Thành công') {
                $paidBookings[] = $b;
            }
        }
        $this->render('bookings', ['bookings' => $paidBookings]);
    }

    /**
     * Display a detailed view of a single booking.  Includes seat‑level
     * information, ticket codes, performance details and payment info.
     * Only the owner of the booking can view it.  If the booking
     * doesn't exist or belongs to another user, the user is redirected
     * to the bookings list.
     */
    public function detail(): void
    {
        // Require login
        if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
            $_SESSION['error'] = 'Bạn cần đăng nhập để xem vé.';
            $this->redirect('index.php');
            return;
        }
        $user = $_SESSION['user'];
        // Admins should not access customer booking detail
        if (($user['user_type'] ?? '') === 'admin') {
            // Redirect administrators to the admin portal when attempting to view customer bookings
            $this->redirect('../admin/index.php?pg=admin-index');
            return;
        }
        $bookingId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($bookingId <= 0) {
            $this->redirect('index.php?pg=bookings');
            return;
        }
        $bookingModel = new Booking();
        $booking = $bookingModel->find($bookingId);
        if (!$booking || $booking['user_id'] != $user['user_id']) {
            $_SESSION['error'] = 'Không tìm thấy đơn hàng.';
            $this->redirect('index.php?pg=bookings');
            return;
        }
        // Fetch performance and show details using the stored procedure only.  No inline SQL is used here.
        $db = \App\Models\Database::connect();
        $perfStmt = $db->prepare('CALL proc_get_performance_by_id(:id)');
        $perfStmt->execute(['id' => $booking['performance_id']]);
        $performance = $perfStmt->fetch();
        // Drain any remaining result sets and free the connection
        $perfStmt->closeCursor();
        // Fetch show title and info
        $showModel = new \App\Models\Show();
        $show = $showModel->find($performance['show_id'] ?? 0);
        // Fetch payment
        $paymentModel = new \App\Models\Payment();
        $payment = $paymentModel->findByBooking($bookingId);
        // Fetch user detail for displaying the full name in the booking detail
        $detailModel = new \App\Models\UserDetail();
        $userDetail = $detailModel->find((int)$booking['user_id']);
        $this->render('booking_detail', [
            'booking'     => $booking,
            'performance' => $performance,
            'show'        => $show,
            'payment'     => $payment,
            'userDetail'  => $userDetail
        ]);
    }
}