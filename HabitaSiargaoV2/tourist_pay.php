<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'tourist') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$userId = $_SESSION['user_id'];
$bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;

if ($bookingId <= 0) {
    header('Location: dashboards/tourist_dashboard.php?error=' . urlencode('Invalid booking.'));
    exit;
}

$stmt = $pdo->prepare("
    SELECT b.*, op.ewallet_number, op.payout_method, u.name as owner_name
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    JOIN users u ON p.owner_id = u.id
    LEFT JOIN owner_profiles op ON p.owner_id = op.user_id
    WHERE b.id = :id AND b.user_id = :uid
");
$stmt->execute([':id' => $bookingId, ':uid' => $userId]);
$booking = $stmt->fetch();

if (!$booking) {
    header('Location: dashboards/tourist_dashboard.php?error=' . urlencode('Booking not found.'));
    exit;
}

if ($booking['status'] !== 'pending') {
    header('Location: dashboards/tourist_dashboard.php?error=' . urlencode('Only pending bookings can be paid.'));
    exit;
}

$down = $booking['downpayment_amount'] !== null ? (float)$booking['downpayment_amount'] : ($booking['total_price'] * 0.5);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $method = trim($_POST['payment_method'] ?? '');
    $ref    = trim($_POST['payment_ref'] ?? '');

    if ($method === '' || $ref === '') {
        $errors[] = 'Payment method and reference are required.';
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare("\n                UPDATE bookings\n                SET payment_status = 'partially_paid',\n                    payment_method = :method,\n                    payment_ref = :ref\n                WHERE id = :id AND user_id = :uid\n            ");
            $update->execute([
                ':method' => $method,
                ':ref'    => $ref,
                ':id'     => $bookingId,
                ':uid'    => $userId,
            ]);

            $insertTx = $pdo->prepare("\n                INSERT INTO payment_transactions (booking_id, user_id, amount, method, reference)\n                VALUES (:bid, :uid, :amount, :method, :ref)\n            ");
            $insertTx->execute([
                ':bid'    => $bookingId,
                ':uid'    => $userId,
                ':amount' => $down,
                ':method' => $method,
                ':ref'    => $ref,
            ]);

            $pdo->commit();
            header('Location: dashboards/tourist_dashboard.php?paid=1');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to record payment.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Pay Downpayment | HabitaSiargao</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
            margin: 0;
            padding: 2rem 0;
            line-height: 1.6;
        }
        .auth-card {
            max-width: 400px;
            margin: 2rem auto;
            padding: 2rem;
            background-color: #fff;
            border: 1px solid #ddd;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .auth-card p {
            margin: 0 0 1.5rem 0;
            color: #555;
            font-size: 1.1rem;
            padding: 0.8rem 0;
            border-bottom: 1px solid #eee;
        }
        .auth-card label {
            display: block;
            margin: 1.2rem 0 0.6rem;
            color: #444;
            font-weight: 500;
            font-size: 0.95rem;
        }
        .auth-card h1 {
            margin: 0 0 2rem 0;
            color: #1a6d6d;
            text-align: center;
            font-size: 1.8rem;
            font-weight: 600;
        }
        .auth-link {
            text-align: center;
            margin: 1.5rem 0 0;
            padding-top: 1rem;
            border-top: 1px solid #eee;
        }
    </style>
</head>
<body class="auth-page">
    <div class="auth-card">
        <h1>Pay 50% Downpayment</h1>
        <p><strong>Booking ID:</strong> <?= (int)$booking['id'] ?></p>
        <p><strong>Total price:</strong> ₱<?= number_format($booking['total_price'], 2) ?></p>
        <p><strong>Downpayment (50%):</strong> ₱<?= number_format($down, 2) ?></p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $e) echo '<p>'.htmlspecialchars($e).'</p>'; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <?php if (!empty($booking['ewallet_number']) && $booking['payout_method'] === 'gcash'): ?>
                <div class="alert alert-info" style="background-color: #e3f2fd; padding: 1rem; border-radius: 4px; margin-bottom: 1.5rem;">
                    <p><strong>Please send your downpayment to the owner's GCash number:</strong></p>
                    <p style="font-size: 1.5rem; font-weight: bold; text-align: center; margin: 1rem 0;">
                        <?= htmlspecialchars($booking['ewallet_number']) ?>
                    </p>
                    <p>Owner: <?= htmlspecialchars($booking['owner_name']) ?></p>
                    <p style="margin-top: 1rem;">
                        <small>Note: Please include your booking ID (<?= (int)$booking['id'] ?>) in the payment reference.</small>
                    </p>
                </div>
            <?php endif; ?>

            <label>Payment Method
                <select name="payment_method" required>
                    <option value="gcash" <?= (empty($booking['payout_method']) || $booking['payout_method'] === 'gcash') ? 'selected' : '' ?>>GCash</option>
                    <?php if (!empty($booking['payout_method']) && $booking['payout_method'] !== 'gcash'): ?>
                        <option value="<?= htmlspecialchars($booking['payout_method']) ?>" selected>
                            <?= strtoupper(htmlspecialchars($booking['payout_method'])) ?>
                        </option>
                    <?php endif; ?>
                    <option value="bank">Bank Transfer</option>
                    <option value="paypal">PayPal</option>
                </select>
            </label>
            <label>Payment reference
                <input type="text" name="payment_ref" placeholder="e.g. GCash Ref No." required>
            </label>
            <button type="submit" class="btn-primary">Mark as Paid</button>
        </form>
        <p class="auth-link"><a href="dashboards/tourist_dashboard.php">Back to dashboard</a></p>
    </div>
</body>
</html>