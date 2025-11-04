<?php
namespace App\Models;

/**
 * Booking model encapsulates booking and ticket creation.  A booking
 * belongs to a user and a specific performance and has one or more
 * associated tickets.  Payment status and booking status are tracked.
 */
class Booking extends Database
{
    /**
     * Create a new booking with tickets.  Returns the new booking ID
     * or false on failure.  The operation is wrapped in a transaction
     * to guarantee consistency.
     *
     * @param int   $userId
     * @param int   $performanceId
     * @param array $seatIds List of selected seat IDs
     * @param float $total   Total amount to charge
     * @return int|false
     */
 public function create(int $userId, int $performanceId, array $seatIds, float $total)
{
    $pdo = $this->getConnection();
    try {
        // Enable explicit exception mode (redundant safety)
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $pdo->beginTransaction();

        // Call stored procedure to create the booking
        $stmt = $pdo->prepare('CALL proc_create_booking(:uid, :pid, :total)');
        $stmt->execute([
            'uid'   => $userId,
            'pid'   => $performanceId,
            'total' => $total
        ]);

        // Fetch the result (booking_id)
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        // Extract booking ID
        $bookingId = isset($row['booking_id']) ? (int)$row['booking_id'] : 0;

        // DEBUG: show what the stored procedure returned
        if (!$bookingId) {
            throw new \Exception('Stored procedure did not return a valid booking_id');
        }

        // Prepare ticket creation procedure
        $ticketStmt = $pdo->prepare('CALL proc_create_ticket(:bid, :seat, :code)');

        foreach ($seatIds as $sid => $price) {
            // Generate random ticket code: 3 letters + 6 digits
            $letters = '';
            for ($i = 0; $i < 3; $i++) {
                $letters .= chr(random_int(65, 90));
            }
            $numbers = '';
            for ($i = 0; $i < 6; $i++) {
                $numbers .= (string)random_int(0, 9);
            }
            $code = $letters . $numbers;

            // Execute proc_create_ticket for each seat
            $ticketStmt->execute([
                'bid'  => $bookingId,
                'seat' => $sid,
                'code' => $code
            ]);

            // drain the result set
            $ticketStmt->closeCursor();
        }

        // Commit all inserts
        $pdo->commit();

        return $bookingId;

    } catch (\Throwable $e) {
        // Rollback the transaction
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Debugging output (remove in production)
        echo '<pre style="color:red;">';
        echo "⚠️ Booking creation failed:\n";
        echo "Error message: " . $e->getMessage() . "\n";
        if (isset($e->errorInfo)) {
            echo "SQLSTATE: " . ($e->errorInfo[0] ?? 'N/A') . "\n";
            echo "Driver code: " . ($e->errorInfo[1] ?? 'N/A') . "\n";
            echo "SQL message: " . ($e->errorInfo[2] ?? 'N/A') . "\n";
        }
        echo "</pre>";

        return false;
    }
}

    /**
     * Retrieve a booking with its associated tickets.
     *
     * @param int $id
     * @return array|null
     */
    public function find(int $id)
    {
        $pdo = $this->getConnection();
        // Use the stored procedure exclusively to retrieve booking with tickets.  No
        // fallback manual query is executed.  If the procedure fails or
        // returns no rows, null is returned.
        try {
            $stmt = $pdo->prepare('CALL proc_get_booking_with_tickets(:bid)');
            $stmt->execute(['bid' => $id]);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();
        } catch (\Throwable $ex) {
            $rows = [];
        }
        if (!$rows) {
            return null;
        }
        // Initialise booking data from the first row
        $first = $rows[0];
        // Determine the payment status by looking up the latest payment record
        $paymentStatus = 'Đang chờ';
        try {
            $paymentModel = new \App\Models\Payment();
            $payment      = $paymentModel->findByBooking((int)$first['booking_id']);
            if ($payment && isset($payment['status'])) {
                $paymentStatus = $payment['status'];
            }
        } catch (\Throwable $e) {
            // If payment lookup fails, default to pending
            $paymentStatus = 'Đang chờ';
        }
        $bookingData = [
            'booking_id'     => $first['booking_id'],
            'user_id'        => $first['user_id'],
            'performance_id' => $first['performance_id'],
            'total_amount'   => $first['total_amount'],
            'booking_status' => $first['booking_status'],
            // Payment status is derived from the payments table (Thành công/Thất bại/Đang chờ)
            'payment_status' => $paymentStatus,
            'created_at'     => $first['created_at'],
        ];
        // Build tickets array
        $tickets = [];
        foreach ($rows as $row) {
            if (!empty($row['ticket_id'])) {
                $tickets[] = [
                    'ticket_id'    => $row['ticket_id'],
                    'ticket_code'  => $row['ticket_code'] ?? '',
                    'row_char'     => $row['row_char'],
                    'seat_number'  => $row['seat_number'],
                    'category_name'=> $row['category_name'],
                    'color_class'  => $row['color_class'],
                    'price'        => $row['ticket_price'],
                ];
            }
        }
        $bookingData['tickets'] = $tickets;
        return $bookingData;
    }

    /**
     * Update payment and booking status.  On success returns true.
     *
     * @param int    $bookingId
     * @param string $bookingStatus
     * @param string $paymentStatus
     * @return bool
     */
    /**
     * Update a booking's status and optionally the associated payment status.
     *
     * The payment_status column has been removed from the bookings table.
     * When a paymentStatus is provided, the latest payment for the booking
     * will be updated via the Payment model.  The booking_status is
     * persisted via the `proc_update_booking_status` stored procedure.
     *
     * @param int         $bookingId      Booking identifier
     * @param string      $bookingStatus  New booking status (Đang xử lý/Đã hoàn thành/Đã hủy)
     * @param string|null $paymentStatus  Optional payment status (Đang chờ/Thành công/Thất bại)
     * @return bool                      True on success
     */
    public function updateStatus(int $bookingId, string $bookingStatus, ?string $paymentStatus = null): bool
    {
        $pdo = $this->getConnection();
        // Call stored procedure to update only the booking_status.  The procedure
        // definition was modified to accept two parameters.
        $stmt = $pdo->prepare('CALL proc_update_booking_status(:id, :b)');
        $result = $stmt->execute([
            'id' => $bookingId,
            'b'  => $bookingStatus
        ]);
        $stmt->closeCursor();
        // If a payment status is provided, update the latest payment record for this booking
        if ($paymentStatus !== null) {
            try {
                $paymentModel = new \App\Models\Payment();
                $payment      = $paymentModel->findByBooking($bookingId);
                if ($payment && isset($payment['vnp_txn_ref'])) {
                    $paymentModel->updateStatusByTxnRef($payment['vnp_txn_ref'], $paymentStatus, null, null);
                }
            } catch (\Throwable $e) {
                // ignore payment update errors
            }
        }
        return (bool)$result;
    }

    /**
     * Retrieve bookings for a user.
     *
     * @param int $userId
     * @return array
     */
    public function forUser(int $userId): array
    {
        $pdo = $this->getConnection();
        $stmt = $pdo->prepare('CALL proc_get_bookings_by_user(:uid)');
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();
        return $rows;
    }

    /**
     * Retrieve all bookings (staff view).
     *
     * @return array
     */
    public function all(): array
    {
        // Use stored procedure for admin/staff booking list
        $pdo = $this->getConnection();
        $stmt = $pdo->query('CALL proc_get_all_bookings()');
        $rows = $stmt->fetchAll();
        $stmt->closeCursor();
        return $rows;
    }

    /**
     * Retrieve bookings with seat details for a user.  Seat numbers are
     * concatenated into a single string (e.g. "A1, A2").
     *
     * @param int $userId
     * @return array
     */
    public function forUserDetailed(int $userId): array
    {
        $pdo = $this->getConnection();
        // Use the stored procedure exclusively; return an empty array if unavailable
        try {
            $stmt = $pdo->prepare('CALL proc_get_user_bookings_detailed(:uid)');
            $stmt->execute(['uid' => $userId]);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();
            return $rows ?: [];
        } catch (\Throwable $ex) {
            return [];
        }
    }

    /**
     * Retrieve all bookings for administrative overview.  This is an alias
     * for the all() method to make its purpose explicit when called
     * from the admin controller.
     *
     * @return array
     */
    public function ad_getAllBookings(): array
    {
        return $this->all();
    }
}