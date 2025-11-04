<?php
namespace App\Controllers;

use App\Models\Booking;

/**
 * PaymentController shows the payment screen for the current booking and
 * handles completing or cancelling the payment.  A simple countdown
 * timer is implemented client‑side to cancel automatically after five
 * minutes.
 */
class PaymentController extends BaseController
{
    public function pay(): void
    {
        if (empty($_SESSION['current_booking'])) {
            $this->redirect('index.php');
            return;
        }
        // Expire any pending payments older than the allowed time (15 minutes).
        // This ensures bookings and payments are cancelled automatically before
        // showing the payment page.  The method will update both payment and
        // booking statuses as necessary and free up seats.
        $paymentExpiryModel = new \App\Models\Payment();
        $paymentExpiryModel->expirePendingPayments();
        $bookingModel = new Booking();
        $bookingId = $_SESSION['current_booking'];
        $booking = $bookingModel->find($bookingId);
        if (!$booking) {
            unset($_SESSION['current_booking']);
            $this->redirect('index.php');
            return;
        }
        // Handle payment completion manually (fallback) if admin instructs the customer to
        // mark the booking as paid.  We update the booking status and redirect to
        // the detail page with a `paid` flag instead of setting a flash message.
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete'])) {
            // Mark booking as completed and payment as successful.  Payment status is stored
            // in the payments table (Thành công) and booking status is Đã hoàn thành.
            $bookingModel->updateStatus($bookingId, 'Đã hoàn thành', 'Thành công');
            // Once paid, clear the current booking session variable
            unset($_SESSION['current_booking']);
            // Redirect to booking detail page and indicate payment success via query parameter
            $this->redirect('index.php?pg=booking-detail&id=' . $bookingId . '&paid=1');
            return;
        }
        // Handle cancellation via GET parameter
        if (isset($_GET['cancel']) && $_GET['cancel'] == '1') {
            // Cancel booking and mark payment as failed.  Payment status is Thất bại.
            $bookingModel->updateStatus($bookingId, 'Đã hủy', 'Thất bại');
            unset($_SESSION['current_booking']);
            $_SESSION['error'] = 'Đơn hàng đã được hủy do hết thời gian giữ chỗ.';
            $this->redirect('index.php');
            return;
        }
        // Render payment view; includes VNPay button
        $this->render('pay', [
            'booking' => $booking
        ]);
    }

    /**
     * Initiates a VNPay payment for the current booking.  This method
     * constructs a signed VNPay URL and redirects the user to the
     * gateway.  A unique transaction reference is generated and
     * recorded in the payments table.
     */
    public function vnpayPayment(): void
    {
        // Require a current booking in the session
        if (empty($_SESSION['current_booking'])) {
            $this->redirect('index.php');
            return;
        }
        $bookingId = (int)$_SESSION['current_booking'];
        // Fetch booking to get amount and ensure it exists
        $bookingModel = new \App\Models\Booking();
        $booking = $bookingModel->find($bookingId);
        if (!$booking) {
            unset($_SESSION['current_booking']);
            $this->redirect('index.php');
            return;
        }
        // Compute total amount (in VND) from booking tickets.  Cast to
        // integer to avoid floating point issues when multiplying by 100.
        $total = 0;
        foreach ($booking['tickets'] as $t) {
            $total += $t['price'];
        }
        // Generate a unique transaction reference
        $txnRef = 'STG' . date('YmdHis') . rand(1000, 9999);
        // Create payment record
        $paymentModel = new \App\Models\Payment();
        // When using VNPay, mark the payment method accordingly
        $paymentModel->create($bookingId, $total, $txnRef, 'VNPAY');
        // Build VNPay request data
        require_once __DIR__ . '/../../config/vnpay.php';
        $vnp_Version    = '2.1.0';
        $vnp_TmnCode    = VNPAY_TMN_CODE;
        $vnp_HashSecret = VNPAY_HASH_SECRET;
        $vnp_Url        = VNPAY_URL;
        $vnp_ReturnUrl  = VNPAY_RETURN_URL;
        $vnp_TxnRef     = $txnRef;
        // VNPay order info should avoid special characters like # or accents.
        $vnp_OrderInfo  = 'Thanh toan don hang ' . $bookingId;
        // Order type can be set to "billpayment" to comply with VNPay docs.
        $vnp_OrderType  = 'billpayment';
        // Multiply by 100 to convert to VNPay's smallest unit (dong * 100).
        // Cast to integer to remove any fractional part.
        $vnp_Amount     = (int)round($total * 100);
        $vnp_Locale     = 'vn';
        // BankCode can be provided via query parameter to allow users to choose payment method
        $vnp_BankCode   = '';
        // Accept both `bank`, `bank_code` and `bankCode` for backward compatibility
        if (!empty($_GET['bank'])) {
            $vnp_BankCode = preg_replace('/[^A-Za-z0-9]/', '', $_GET['bank']);
        } elseif (!empty($_GET['bank_code'])) {
            $vnp_BankCode = preg_replace('/[^A-Za-z0-9]/', '', $_GET['bank_code']);
        } elseif (!empty($_GET['bankCode'])) {
            $vnp_BankCode = preg_replace('/[^A-Za-z0-9]/', '', $_GET['bankCode']);
        }
        $vnp_IpAddr     = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        // Set expiration time to 15 minutes from now.  VNPay's sandbox
        // will return error code 15 (expired transaction) if the
        // timestamp is earlier than the gateway's clock.  Adding a
        // generous 15‑minute window reduces the chance of mismatch due
        // to clock drift between the local server and VNPay servers.
        $vnp_ExpireDate = date('YmdHis', strtotime('+15 minutes'));
        $inputData = [
            'vnp_Version'    => $vnp_Version,
            'vnp_TmnCode'    => $vnp_TmnCode,
            'vnp_Amount'     => $vnp_Amount,
            'vnp_Command'    => 'pay',
            'vnp_CreateDate' => date('YmdHis'),
            'vnp_CurrCode'   => 'VND',
            'vnp_ExpireDate' => $vnp_ExpireDate,
            'vnp_IpAddr'     => $vnp_IpAddr,
            'vnp_Locale'     => $vnp_Locale,
            'vnp_OrderInfo'  => $vnp_OrderInfo,
            'vnp_OrderType'  => $vnp_OrderType,
            'vnp_ReturnUrl'  => $vnp_ReturnUrl,
            'vnp_TxnRef'     => $vnp_TxnRef
        ];

        if (!empty($vnp_BankCode)) {
            $inputData['vnp_BankCode'] = $vnp_BankCode;
        }
        // Sort data and build the query and hash strings following VNPay sample.
        // See official sample code for reference: ksort(), then URL‑encode both
        // keys and values for the HMAC input.  The first parameter is not
        // prefixed with '&' in the hash string.
        ksort($inputData);
        $queryString = '';
        $hashString  = '';
        $first       = true;
        foreach ($inputData as $key => $value) {
            $encodedKey   = urlencode($key);
            $encodedValue = urlencode((string)$value);
            // Build the query string (always separated by '&')
            $queryString .= $encodedKey . '=' . $encodedValue . '&';
            // Build the hash data string
            if ($first) {
                $hashString .= $encodedKey . '=' . $encodedValue;
                $first = false;
            } else {
                $hashString .= '&' . $encodedKey . '=' . $encodedValue;
            }
        }
        $vnp_SecureHash = hash_hmac('sha512', $hashString, $vnp_HashSecret);
        $queryString   .= 'vnp_SecureHash=' . $vnp_SecureHash;
        $paymentUrl     = $vnp_Url . '?' . $queryString;
        // Redirect to VNPay gateway
        header('Location: ' . $paymentUrl);
        exit;
    }

    /**
     * Handles the return URL from VNPay after the user completes or
     * cancels payment.  VNPay provides several query parameters
     * including the transaction reference, response code and
     * transaction status.  This method verifies the secure hash,
     * updates the payment and booking records accordingly, and
     * displays a success or failure message.
     */
    public function vnpayReturn(): void
    {
        // Capture all VNPay return parameters
        $vnpData = [];
        foreach ($_GET as $key => $value) {
            if (substr($key, 0, 4) === 'vnp_') {
                $vnpData[$key] = $value;
            }
        }
        $vnp_SecureHash = $vnpData['vnp_SecureHash'] ?? '';
        unset($vnpData['vnp_SecureHash']);
        // Load config
        require_once __DIR__ . '/../../config/vnpay.php';
        // Sort data for hash calculation
        ksort($vnpData);
        // Build the hash data string using the same encoding rules as the
        // VNPay sample.  Keys and values are URL‑encoded and joined by &.
        $hashdata = '';
        $i = 0;
        foreach ($vnpData as $key => $val) {
            $encodedKey = urlencode($key);
            $encodedVal = urlencode((string)$val);
            if ($i === 0) {
                $hashdata = $encodedKey . '=' . $encodedVal;
            } else {
                $hashdata .= '&' . $encodedKey . '=' . $encodedVal;
            }
            $i++;
        }
        $calculatedHash = hash_hmac('sha512', $hashdata, VNPAY_HASH_SECRET);
        $paymentModel = new \App\Models\Payment();
        $bookingModel = new \App\Models\Booking();
        // Verify hash
        if (hash_equals($calculatedHash, $vnp_SecureHash)) {
            $txnRef = $vnpData['vnp_TxnRef'] ?? '';
            $payment = $paymentModel->findByTxnRef($txnRef);
            if ($payment) {
                // Determine payment result
                $responseCode = $vnpData['vnp_ResponseCode'] ?? '';
                $transStatus  = $vnpData['vnp_TransactionStatus'] ?? '';
                $bankCode     = $vnpData['vnp_BankCode'] ?? null;
                $payDate      = $vnpData['vnp_PayDate'] ?? null;
                if ($responseCode === '00' && $transStatus === '00') {
                    // Check amount consistency: VNPay returns vnp_Amount in the smallest unit (VND * 100)
                    $paidAmount = isset($vnpData['vnp_Amount']) ? (int)$vnpData['vnp_Amount'] / 100 : 0;
                    if ((int)$paidAmount === (int)$payment['amount']) {
                        // Successful payment: update booking and payment statuses.  Payment status
                        // is set to 'Thành công' and booking to 'Đã hoàn thành'.  The updateStatus
                        // method will update both tables accordingly.
                        $bookingModel->updateStatus($payment['booking_id'], 'Đã hoàn thành', 'Thành công');
                        $redirectBooking = $payment['booking_id'];
                    } else {
                        // Amount mismatch: mark payment as failed and cancel booking
                        $bookingModel->updateStatus($payment['booking_id'], 'Đã hủy', 'Thất bại');
                        $_SESSION['error'] = 'Số tiền thanh toán không khớp. Giao dịch bị từ chối.';
                    }
                } else {
                    // Failed payment or cancelled: mark booking and payment as failed
                    $bookingModel->updateStatus($payment['booking_id'], 'Đã hủy', 'Thất bại');
                    $_SESSION['error'] = 'Thanh toán thất bại hoặc bị hủy. Vui lòng thử lại.';
                }
            } else {
                // Unknown payment reference
                $_SESSION['error'] = 'Không tìm thấy giao dịch thanh toán.';
            }
        } else {
            // Hash mismatch
            $_SESSION['error'] = 'Xác minh chữ ký không thành công.';
        }
        // Always unset current booking after return
        unset($_SESSION['current_booking']);
        // If a redirect booking is set, redirect to its detail page.  Append a
        // `paid` flag when the payment succeeded so the detail view can display
        // a contextual success message without relying on flash data.
        if (isset($redirectBooking) && $redirectBooking > 0) {
            $this->redirect('index.php?pg=booking-detail&id=' . $redirectBooking . '&paid=1');
        } else {
            // Redirect to home in other cases (failed or unknown reference)
            $this->redirect('index.php');
        }
    }
}