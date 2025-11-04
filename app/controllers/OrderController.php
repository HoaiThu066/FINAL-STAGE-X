<?php
namespace App\Controllers;

use App\Models\Booking;
use App\Models\Show;

/**
 * OrderController presents the order summary after seat selection and
 * processes the booking when the form is submitted.  It requires the
 * user to be logged in (either customer or staff).  If not logged
 * in the user is redirected to the login page.
 */
class OrderController extends BaseController
{
    public function summary(): void
    {
        // Ensure there is a selection in the session
        if (empty($_SESSION['selected_performance']) || empty($_SESSION['selected_seats'])) {
            $this->redirect('index.php');
            return;
        }
        $performanceId = $_SESSION['selected_performance'];
        $seats = $_SESSION['selected_seats'];
        // Calculate total
        $total = array_sum($seats);
        // Get performance and show details via stored procedures.  The
        // performance procedure joins the theatre name and returns all
        // fields required by the template.  We avoid embedding raw
        // SQL here for maintainability.
        $showModel = new Show();
        $db = \App\Models\Database::connect();
        $perfStmt = $db->prepare('CALL proc_get_performance_by_id(:id)');
        $perfStmt->execute(['id' => $performanceId]);
        $performance = $perfStmt->fetch();
        // Drain additional result sets and free connection
        $perfStmt->closeCursor();
        $show = $showModel->find($performance['show_id']);
        // Fetch seat labels for summary via stored procedure.  Pass the
        // selected seat IDs as a comma‑separated string to the routine.
        $seatIds = array_keys($seats);
        $idsStr  = implode(',', $seatIds);
        $seatStmt = $db->prepare('CALL proc_get_seat_labels_by_ids(:ids)');
        $seatStmt->execute(['ids' => $idsStr]);
        $seatRows = [];
        while ($row = $seatStmt->fetch()) {
            $seatRows[(int)$row['seat_id']] = $row['seat_label'];
        }
        $seatStmt->closeCursor();


        // Handle form submission to create booking
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Must be logged in and user data stored as an array
            if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
                $_SESSION['error'] = 'Bạn cần đăng nhập để đặt vé.';
            } else {
                // Safely obtain user ID from session
                $userId = (int)($_SESSION['user']['user_id'] ?? 0);
                if ($userId <= 0) {
                    $_SESSION['error'] = 'Thông tin người dùng không hợp lệ. Vui lòng đăng nhập lại.';
                } else {
                    $bookingModel = new Booking();
                    $bookingId = $bookingModel->create($userId, $performanceId, $seats, $total);
                    if ($bookingId) {
                        // Clear selected seats
                        unset($_SESSION['selected_seats'], $_SESSION['selected_performance']);
                        $_SESSION['current_booking'] = $bookingId;
                        $this->redirect('index.php?pg=pay');
                        return;
                    } else {
                        $_SESSION['error'] = 'Không thể tạo đơn hàng. Vui lòng thử lại.';
                    }
                }
            }
        }
        $this->render('order', [
            'performance' => $performance,
            'show' => $show,
            'seats' => $seats,
            'seatRows' => $seatRows,
            'total' => $total
        ]);
    }
}