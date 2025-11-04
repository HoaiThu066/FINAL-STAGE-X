<?php
/**
 * Controller for managing bookings (orders) in the admin area.
 *
 * This controller provides an interface for administrators to view
 * and filter all bookings.  Filtering is performed in-memory on
 * the dataset returned from the Booking model for demonstration
 * purposes; in a production environment server side filtering or
 * stored procedures should be used.
 */
namespace App\Controllers;

use App\Models\Booking;

class TransactionsController extends AdBaseController
{
    /**
     * Display the list of bookings with optional filters.
     */
    public function index(): void
    {
        if (!$this->ensureAdmin()) return;
        $bookingModel = new Booking();
        $bookings = $bookingModel->ad_getAllBookings();
        // Attach payment status to each booking since the bookings table no longer stores it
        $paymentModel = new \App\Models\Payment();
        foreach ($bookings as &$bk) {
            $payment = $paymentModel->findByBooking((int)($bk['booking_id'] ?? 0));
            $bk['payment_status'] = $payment['status'] ?? 'Đang chờ';
        }
        unset($bk);
        // Retrieve shows and performances for filter dropdowns
        $showModel = new \App\Models\Show();
        $perfModel = new \App\Models\PerformanceModel();
        $showsList = $showModel->all();
        $perfsList = $perfModel->all();
        // Sort bookings by ID for consistent display
        usort($bookings, function ($a, $b) {
            return ($a['booking_id'] ?? 0) <=> ($b['booking_id'] ?? 0);
        });
        // Extract filters from query parameters
        $filterEmail    = isset($_GET['email']) ? trim($_GET['email']) : '';
        $filterBooking  = isset($_GET['booking_id']) ? trim($_GET['booking_id']) : '';
        $filterDate     = isset($_GET['date']) ? trim($_GET['date']) : '';
        $filterShow     = isset($_GET['show']) ? trim($_GET['show']) : '';
        $filterPerf     = isset($_GET['performance']) ? trim($_GET['performance']) : '';
        if ($filterEmail || $filterBooking || $filterDate || $filterShow || $filterPerf) {
            $bookings = array_filter($bookings, function ($b) use ($filterEmail, $filterBooking, $filterDate, $filterShow, $filterPerf) {
                $match = true;
                if ($filterEmail) {
                    $match = $match && (stripos($b['email'], $filterEmail) !== false);
                }
                if ($filterBooking) {
                    $match = $match && ((string)$b['booking_id'] === (string)$filterBooking);
                }
                if ($filterDate) {
                    $match = $match && (strpos($b['created_at'], $filterDate) === 0);
                }
                if ($filterShow) {
                    $match = $match && ((string)($b['show_id'] ?? '') === (string)$filterShow);
                }
                if ($filterPerf) {
                    $match = $match && ((string)($b['performance_id'] ?? '') === (string)$filterPerf);
                }
                return $match;
            });
        }
        // Render the transactions view
        // Render the transactions view outside of its folder.  The index file
        // has been renamed to ad_transaction.php, so omit "/index".  Pass
        // along all filter parameters and lists for rendering.
        $this->renderAdmin('ad_transaction', [
            'bookings'      => $bookings,
            'filterEmail'   => $filterEmail,
            'filterBooking' => $filterBooking,
            'filterDate'    => $filterDate,
            'filterShow'    => $filterShow,
            'filterPerf'    => $filterPerf,
            'showsList'     => $showsList,
            'perfsList'     => $perfsList
        ]);
    }
}