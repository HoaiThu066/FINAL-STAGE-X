<?php
namespace App\Models;

/**
 * Payment model encapsulates persistence of payment records associated
 * with bookings.  Each payment record tracks the VNPay transaction
 * reference along with the payment amount and status.
 */
class Payment extends Database
{
    /**
     * Create a new payment record for a booking.
     *
     * @param int    $bookingId  The associated booking ID
     * @param float  $amount     Total amount of the booking
     * @param string $txnRef     Unique transaction reference sent to VNPay
     * @return int               ID of the new payment record
     */
    public function create(int $bookingId, float $amount, string $txnRef, string $method = 'VNPAY'): int
    {
        // Create a new payment using the stored procedure only.  No fallback
        // insertion is executed in this lighter version.  If the procedure
        // fails or does not return an ID, zero is returned.
        $pdo = $this->getConnection();
        try {
            $stmt = $pdo->prepare('CALL proc_create_payment(:bid, :amount, :status, :ref, :method)');
            $stmt->execute([
                'bid'    => $bookingId,
                'amount' => $amount,
                'status' => 'Đang chờ',
                'ref'    => $txnRef,
                'method' => $method
            ]);
            $result = $stmt->fetch();
            $stmt->closeCursor();
            return isset($result['payment_id']) ? (int)$result['payment_id'] : 0;
        } catch (\Throwable $ex) {
            return 0;
        }
    }

    /**
     * Find a payment by its VNPay transaction reference.
     *
     * @param string $txnRef
     * @return array|null
     */
    public function findByTxnRef(string $txnRef): ?array
    {
        $pdo = $this->getConnection();
        $stmt = $pdo->prepare('CALL proc_get_payment_by_txn(:ref)');
        $stmt->execute(['ref' => $txnRef]);
        $result = $stmt->fetch();
        $stmt->closeCursor();
        return $result ?: null;
    }

    /**
     * Find the payment associated with a booking.  Returns the most
     * recent payment record or null if none exists.  A fallback query
     * is used if stored procedures are unavailable.
     *
     * @param int $bookingId
     * @return array|null
     */
    public function findByBooking(int $bookingId): ?array
    {
        $pdo = $this->getConnection();
        // Use stored procedure to fetch all payments for a booking.  If the
        // procedure is not available return null.  The procedure should
        // return payments ordered by created_at; the last record is the latest.
        try {
            $stmt = $pdo->prepare('CALL proc_get_payments_by_booking(:bid)');
            $stmt->execute(['bid' => $bookingId]);
            $rows = $stmt->fetchAll();
            $stmt->closeCursor();
            if (!$rows) return null;
            return $rows[count($rows) - 1];
        } catch (\Throwable $ex) {
            return null;
        }
    }

    /**
     * Update a payment's status using its VNPay transaction reference.
     * Also persists additional VNPay fields for auditing.
     *
     * @param string      $txnRef
     * @param string      $status
     * @param string|null $bankCode
     * @param string|null $payDate
     * @return bool
     */
    public function updateStatusByTxnRef(string $txnRef, string $status, ?string $bankCode, ?string $payDate): bool
    {
        $pdo = $this->getConnection();
        $stmt = $pdo->prepare('CALL proc_update_payment_status(:ref, :status, :bank, :payDate)');
        $result = $stmt->execute([
            'ref'    => $txnRef,
            'status' => $status,
            'bank'   => $bankCode,
            'payDate'=> $payDate
        ]);
        $stmt->closeCursor();
        return $result;
    }

    /**
     * Expire pending payments that have been waiting longer than 15 minutes.
     * This calls the stored procedure proc_expire_pending_payments which
     * updates payment statuses to 'Thất bại', cancels associated bookings,
     * frees up seats in seat_performance, and sets ticket status to 'Đã hủy'.
     *
     * This method is best‑effort; it quietly ignores any database errors.
     *
     * @return void
     */
    public function expirePendingPayments(): void
    {
        $pdo = $this->getConnection();
        try {
            // Call the expiry procedure; consume any result set to close the cursor
            $stmt = $pdo->query('CALL proc_expire_pending_payments()');
            if ($stmt) {
                $stmt->fetchAll();
                $stmt->closeCursor();
            }
        } catch (\Throwable $ex) {
            // Ignore exceptions; expiry is not critical for page rendering
        }
    }
}