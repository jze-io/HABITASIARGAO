<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db_connect.php';

if ($_SESSION['role'] !== 'tourist') {
    if ($_SESSION['role'] === 'owner') {
        header('Location: owner_dashboard.php');
    } else {
        header('Location: admin_dashboard.php');
    }
    exit;
}

$location = $_GET['location'] ?? '';
$maxPrice = $_GET['max_price'] ?? '';
$prefillCheckIn = $_GET['check_in'] ?? '';
$prefillCheckOut = $_GET['check_out'] ?? '';
$prefillTimeIn = $_GET['time_in'] ?? '';
$prefillTimeOut = $_GET['time_out'] ?? '';

$query = "
    SELECT p.*, u.name AS owner_name,
           SUM(CASE WHEN b.status = 'confirmed' THEN 1 ELSE 0 END) AS active_bookings
    FROM properties p
    JOIN users u ON p.owner_id = u.id
    LEFT JOIN bookings b ON b.property_id = p.id
    WHERE p.status='approved'
";
$params = [];

if ($location !== '') {
    $query .= ' AND p.location = ?';
    $params[] = $location;
}
if ($maxPrice !== '') {
    $query .= ' AND p.price_per_night <= ?';
    $params[] = $maxPrice;
}

$stmt = $pdo->prepare($query . ' GROUP BY p.id ORDER BY p.created_at DESC');
$stmt->execute($params);
$properties = $stmt->fetchAll();

$bookingsStmt = $pdo->prepare("
    SELECT b.*, p.name AS property_name,
           r.rating AS review_rating,
           r.comment AS review_comment
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    LEFT JOIN reviews r
        ON r.property_id = b.property_id AND r.user_id = b.user_id
    WHERE b.user_id = ?
    ORDER BY b.created_at DESC
");
$bookingsStmt->execute([$_SESSION['user_id']]);
$bookings = $bookingsStmt->fetchAll();

// Fetch active voucher (unused, not expired)
$voucherStmt = $pdo->prepare("
    SELECT * FROM vouchers
    WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
    ORDER BY created_at DESC
    LIMIT 1
");
$voucherStmt->execute([$_SESSION['user_id']]);
$activeVoucher = $voucherStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Your Stay | HabitaSiargao</title>
    <link rel="stylesheet" href="../css/style.css">
    <style>
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            overflow-y: auto;
            padding: 2rem 0;
        }
        
        .modal-content {
            background: white;
            margin: 2rem auto;
            padding: 2rem;
            border-radius: 8px;
            max-width: 800px;
            width: 90%;
            position: relative;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
        }
        
        .close-modal {
            position: absolute;
            top: 1rem;
            right: 1.5rem;
            font-size: 1.8rem;
            cursor: pointer;
            color: #666;
            background: none;
            border: none;
            padding: 0.5rem;
            line-height: 1;
        }
        
        .property-details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin: 1.5rem 0;
        }
        
        .property-main-image {
            width: 100%;
            height: 300px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .property-thumbnails {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 0.5rem;
            margin-top: 0.5rem;
        }
        
        .property-thumbnail {
            width: 100%;
            height: 70px;
            object-fit: cover;
            border-radius: 4px;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .property-thumbnail:hover {
            transform: scale(1.05);
        }
        
        .property-info h3 {
            margin-top: 0;
            color: #1a6d6d;
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }
        
        .property-meta {
            display: flex;
            gap: 1rem;
            margin: 1rem 0;
            color: #666;
            font-size: 0.95rem;
        }
        
        .property-price {
            font-size: 1.5rem;
            color: #1a6d6d;
            font-weight: 600;
            margin: 1rem 0;
        }
        
        .property-description {
            line-height: 1.6;
            margin: 1.5rem 0;
        }
        
        .amenities-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.5rem;
            margin: 1rem 0;
        }
        
        .amenity-tag {
            background: #f0f7f7;
            padding: 0.5rem;
            border-radius: 4px;
            font-size: 0.9rem;
            color: #1a6d6d;
        }
        
        /* Consistent button styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.4rem 0.8rem;
            border-radius: 4px;
            text-decoration: none;
            text-align: center;
            font-size: 0.85rem;
            cursor: pointer;
            border: none;
            transition: all 0.2s ease;
            min-width: 80px;
            height: 36px;
            box-sizing: border-box;
        }
        
        .btn-primary {
            background-color: #1EB2A6;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #1EB2A6;
        }
        
        .btn-danger {
            background-color: #027c8dff;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #b91c1c;
        }
        
        .btn-success {
            background-color: #059669;
            color: white;
        }
        
        .btn-success:hover {
            background-color: #047857;
        }
        
        /* Topbar styles */
        .topbar {
            background-color: #1EB2A6;
            color: white;
            padding: 0.75rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .topbar h1 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }
        
        .topbar nav {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        
        .topbar nav a, .topbar nav span {
            color: white;
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem 0;
        }
        
        .topbar nav a:hover {
            text-decoration: underline;
        }
        
        /* Dashboard content */
        .dashboard-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .panel {
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .panel h2 {
            margin-top: 0;
            margin-bottom: 1.5rem;
            color: #17897fff;
            font-size: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid #e5e7eb;
        }
        
        /* Form styles */
        .grid-3 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
            align-items: end;
        }
        
        .grid-3 .btn {
            margin-top: 0;
            min-width: 100px;
            width: 100%;
        }
        
        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #374151;
        }
        
        input[type="text"],
        input[type="number"],
        input[type="date"],
        input[type="time"],
        select {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 4px;
            font-size: 0.9rem;
        }
        
        /* Table styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            font-size: 0.9rem;
        }
        
        th, td {
            padding: 0.75rem 1rem;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background-color: #f3f4f6;
            font-weight: 600;
            color: #374151;
        }
        
        tr:hover {
            background-color: #f9fafb;
        }
        
        /* Property grid */
        .property-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }
        
        .property-card {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .property-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .property-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        
        .property-details {
            padding: 1.25rem;
        }
        
        .property-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin: 0 0 0.5rem 0;
            color: #111827;
        }
        
        .property-location {
            display: flex;
            align-items: center;
            color: #6b7280;
            font-size: 0.9rem;
            margin-bottom: 0.75rem;
        }
        
        .property-amenities {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin: 0.75rem 0;
        }
        
        .amenity-tag {
            background-color: #e0f2fe;
            color: #0369a1;
            padding: 0.25rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .property-price {
            font-size: 1.25rem;
            font-weight: 700;
            color: #1e40af;
            margin: 0.75rem 0;
        }
        
        .property-actions {
            display: flex;
            gap: 0.75rem;
            margin-top: 1rem;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .grid-3 {
                grid-template-columns: 1fr;
            }
            
            .property-grid {
                grid-template-columns: 1fr;
            }
            
            .dashboard-content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body class="dashboard tourist-dashboard">
<header class="topbar">
    <h1>HabitaSiargao</h1>
    <nav>
        <span>Welcome, <?= htmlspecialchars($_SESSION['name']) ?></span>
        <a href="../logout.php" class="btn btn-danger">Logout</a>
    </nav>
</header>

<main class="dashboard-content">
    <?php if (isset($_GET['cancelled']) && isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success" style="background: #d4edda; color: #155724; padding: 1rem; border-radius: 4px; margin-bottom: 1.5rem; border: 1px solid #c3e6cb;">
            <?= htmlspecialchars($_SESSION['success_message']) ?>
            <?php 
            unset($_SESSION['success_message']);
            unset($_SESSION['voucher_amount']);
            unset($_SESSION['owner_earnings']);
            ?>
        </div>
    <?php endif; ?>
    <section class="panel">
        <h2>Search Stays</h2>
        <form method="get" class="grid-3">
            <label>Location
                <select name="location">
                    <option value="">Any</option>
                    <option value="General Luna">General Luna</option>
                    <option value="Cloud 9">Cloud 9</option>
                    <option value="Pacifico">Pacifico</option>
                    <option value="Pilar">Pilar</option>
                    <option value="Dapa">Dapa</option>
                    <option value="Other">Other</option>
                </select>
            </label>
            <label>Max Price per Night (₱)
                <input type="number" step="0.01" name="max_price" value="<?= htmlspecialchars($maxPrice) ?>">
            </label>
            <button type="submit" class="btn btn-primary">Search</button>
        </form>
    </section>

    <section class="panel">
        <h2>Available Accommodations</h2>
        <div class="property-grid">
            <?php foreach ($properties as $p): 
                // Get all images for this property
                $imagesStmt = $pdo->prepare("SELECT image_path FROM property_images WHERE property_id = ?");
                $imagesStmt->execute([$p['id']]);
                $propertyImages = $imagesStmt->fetchAll(PDO::FETCH_COLUMN);
                $mainImage = !empty($propertyImages) ? $propertyImages[0] : ($p['image_url'] ?: '../assets/placeholder.jpg');
                $isBooked = !empty($p['active_bookings']) && $p['active_bookings'] > 0;
            ?>
                <article class="property-card">
                    <div class="property-image" style="background-image:url('<?= htmlspecialchars($mainImage) ?>')" 
                         onclick="viewPropertyDetails(<?= htmlspecialchars(json_encode($p)) ?>, <?= htmlspecialchars(json_encode($propertyImages)) ?>)"></div>
                    <div class="property-body">
                        <h3 onclick="viewPropertyDetails(<?= htmlspecialchars(json_encode($p)) ?>, <?= htmlspecialchars(json_encode($propertyImages)) ?>)" style="cursor: pointer;">
                            <?= htmlspecialchars($p['name']) ?>
                        </h3>
                        <p class="property-location">
                            <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($p['location']) ?>
                        </p>
                        <p class="property-price">₱<?= number_format($p['price_per_night'], 2) ?> <small>per night</small></p>
                        <p class="property-status <?= $isBooked ? 'booked' : 'available' ?>">
                            <?= $isBooked ? 'Booked' : 'Available' ?>
                        </p>
                        <div class="property-amenities">
                            <?php 
                            $amenities = !empty($p['amenities']) ? explode(',', $p['amenities']) : [];
                            $displayAmenities = array_slice($amenities, 0, 3);
                            foreach ($displayAmenities as $amenity): 
                            ?>
                                <span class="amenity-tag"><?= htmlspecialchars(trim($amenity)) ?></span>
                            <?php endforeach; ?>
                            <?php if (count($amenities) > 3): ?>
                                <span class="amenity-tag">+<?= count($amenities) - 3 ?> more</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($isBooked): ?>
                        <button class="btn btn-secondary" style="width: 100%; margin-top: 1rem; cursor: not-allowed;" disabled>
                            View Details (Booked)
                        </button>
                        <?php else: ?>
                        <button onclick="viewPropertyDetails(<?= htmlspecialchars(json_encode($p)) ?>, <?= htmlspecialchars(json_encode($propertyImages)) ?>)" 
                                class="btn btn-primary" style="width: 100%; margin-top: 1rem;">
                            View Details & Book
                        </button>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
        
        <!-- Property Details Modal -->
        <div id="propertyModal" class="modal">
            <div class="modal-content">
                <button class="close-modal" onclick="closeModal()">&times;</button>
                <div id="propertyModalContent"></div>
            </div>
        </div>

        <!-- Cancellation Policy Modal -->
        <div id="cancellationModal" class="modal">
            <div class="modal-content" style="max-width: 600px;">
                <button class="close-modal" onclick="closeModal('cancellationModal')">&times;</button>
                <h3>Cancellation Policy</h3>
                <div class="cancellation-policy">
                    <p>Please review our cancellation policy before proceeding:</p>
                    <ul>
                        <li>Cancellations made 7 or more days before check-in will receive a 100% refund of the downpayment as a voucher.</li>
                        <li>Cancellations made between 3-6 days before check-in will receive a 50% refund of the downpayment as a voucher.</li>
                        <li>Cancellations made less than 3 days before check-in are not eligible for a voucher.</li>
                        <li>Vouchers are valid for 6 months from the date of issue.</li>
                        <li>Vouchers can be used for any property on our platform.</li>
                    </ul>
                    <p>By clicking "Confirm Cancellation", you agree to these terms and understand that your downpayment will be converted into a voucher according to the policy above.</p>
                    <div class="modal-actions" style="margin-top: 20px; display: flex; justify-content: flex-end; gap: 10px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('cancellationModal')">Close</button>
                        <button type="button" id="confirmCancelBtn" class="btn btn-danger">Confirm Cancellation</button>
                    </div>
                    <form id="cancellationForm" method="post" action="../tourist_cancel_booking.php" style="display: none;">
                        <input type="hidden" name="booking_id" id="cancellationBookingId">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    </form>
                    <?php error_log("Cancellation form loaded"); ?>
                </div>
            </div>
        </div>

        <section class="panel">
            <h2>My Bookings</h2>
            <?php if (isset($_GET['paid']) && $_GET['paid'] === '1'): ?>
                <div style="background: #e8f5e9; color: #2e7d32; padding: 1rem; border-radius: 4px; margin-bottom: 1rem;">
                    Payment successful! Your booking is now confirmed.
                </div>
            <?php endif; ?>
            <?php if ($activeVoucher): ?>
                <p style="font-size:0.9rem; color:#2e7d32; margin-bottom:0.75rem;">
                    You have a voucher: <strong><?= (int)$activeVoucher['discount_percent'] ?>% off</strong>
                    valid until <strong><?= htmlspecialchars($activeVoucher['expires_at']) ?></strong>.
                    It will be applied automatically to your next booking.
                </p>
            <?php endif; ?>
            <table>
                <thead>
                    <tr>
                        <th>Property</th><th>Check-in</th><th>Check-out</th><th>Time-in/out</th>
                        <th>Status</th><th>Total / Payment</th><th>Action</th><th>Review</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['property_name']) ?></td>
                        <td><?= htmlspecialchars($b['check_in']) ?></td>
                        <td><?= htmlspecialchars($b['check_out']) ?></td>
                        <td><?= htmlspecialchars(trim(($b['time_in'] ?? '') . ' - ' . ($b['time_out'] ?? ''))) ?></td>
                        <td><?= htmlspecialchars($b['status']) ?></td>
                        <td>
                            <?php
                            $storedDown = $b['downpayment_amount'];
                            $hasDown = ($storedDown !== null) && ((float)$storedDown > 0);
                            $down = $hasDown ? (float)$storedDown : 0.0;
                            $remaining = max(0, (float)$b['total_price'] - $down);
                            ?>
                            <div>₱<?= number_format($b['total_price'], 2) ?> total</div>
                            <?php if ($hasDown): ?>
                                <div style="font-size:0.8rem;">Downpayment (50%): ₱<?= number_format($down, 2) ?></div>
                                <div style="font-size:0.8rem;">Remaining: ₱<?= number_format($remaining, 2) ?></div>
                            <?php else: ?>
                                <div style="font-size:0.8rem;">No downpayment required (voucher applied or pay in full on site).</div>
                            <?php endif; ?>
                            <div style="font-size:0.8rem; font-weight: <?= ($b['payment_status'] ?? 'unpaid') === 'unpaid' ? 'bold' : 'normal' ?>; color: <?= ($b['payment_status'] ?? 'unpaid') === 'unpaid' ? '#d32f2f' : '#2e7d32' ?>">
                                Payment status: <?= htmlspecialchars($b['payment_status'] ?? 'unpaid') ?>
                            </div>
                        </td>
                        <td>
                            <?php
                            $today = new DateTime('today');
                            $ci = new DateTime($b['check_in']);
                            $canCancel = in_array($b['status'], ['pending','confirmed'], true) && $ci > $today;
                            ?>
                            <?php 
                            $isUnpaid = ($b['payment_status'] ?? 'unpaid') === 'unpaid';
                            $needsPayment = $b['status'] === 'pending' && $isUnpaid && $b['downpayment_amount'] > 0;
                            ?>
                            <?php if ($canCancel): ?>
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <button type="button" class="btn-small btn-danger" 
                                        onclick="showCancellationModal(<?= (int)$b['id'] ?>, '<?= htmlspecialchars($b['check_in']) ?>')">
                                        Cancel &amp; get voucher
                                    </button>
                                    <?php if ($isUnpaid && $b['downpayment_amount'] > 0): ?>
                                        <a href="/HabitaSiargaoV2/tourist_pay.php?booking_id=<?= (int)$b['id'] ?>" 
                                           class="btn-small" 
                                           style="background:#1eb2a6; color:#fff; text-align:center; padding: 0.5rem 1rem; text-decoration: none; border-radius: 4px; font-weight: bold; display: block;">
                                            Pay Now
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($isUnpaid && $b['downpayment_amount'] > 0): ?>
                                <a href="/HabitaSiargaoV2/tourist_pay.php?booking_id=<?= (int)$b['id'] ?>" 
                                   class="btn-small" 
                                   style="background:#1eb2a6; color:#fff; display:inline-block; text-align:center; padding: 0.5rem 1rem; text-decoration: none; border-radius: 4px; font-weight: bold; margin-bottom: 0.25rem;">
                                    Pay Now
                                </a>
                                <div style="font-size: 0.8rem; color: #666;">
                                    Required to confirm booking
                                </div>
                            <?php else: ?>
                                <span>-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $today = new DateTime('today');
                            $co = new DateTime($b['check_out']);
                            $canReview = ($b['status'] === 'confirmed' && $co <= $today);
                            ?>
                            <?php if (!empty($b['review_rating'])): ?>
                                <div class="property-rating">
                                    <span class="rating-stars"><?= str_repeat('★', (int)$b['review_rating']) ?></span>
                                    <span class="rating-number"><?= number_format($b['review_rating'], 1) ?></span>
                                </div>
                            <?php elseif ($canReview): ?>
                                <form method="post" action="../tourist_add_review.php" class="review-form">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                    <select name="rating" required>
                                        <option value="">Rate</option>
                                        <option value="5">★★★★★ (5)</option>
                                        <option value="4">★★★★ (4)</option>
                                        <option value="3">★★★ (3)</option>
                                        <option value="2">★★ (2)</option>
                                        <option value="1">★ (1)</option>
                                    </select>
                                    <input type="text" name="comment" placeholder="Short comment" />
                                    <button type="submit" class="btn-small">Send</button>
                                </form>
                            <?php else: ?>
                                <span>-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </main>

    <script>
    // Function to show cancellation modal
    function showCancellationModal(bookingId, checkInDate) {
        const modal = document.getElementById('cancellationModal');
        const checkIn = new Date(checkInDate);
        const today = new Date();
        const daysUntilCheckIn = Math.ceil((checkIn - today) / (1000 * 60 * 60 * 24));
        
        // Update the booking ID in the form
        document.getElementById('cancellationBookingId').value = bookingId;
        
        // Show the modal
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
        
        // Set up the confirm button
        const confirmBtn = document.getElementById('confirmCancelBtn');
        confirmBtn.onclick = function() {
            // Submit the form
            document.getElementById('cancellationForm').submit();
        };
    }

    // Function to close any modal
    function closeModal(modalId) {
        const modal = document.getElementById(modalId || 'propertyModal');
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
    }

    // Close modal when clicking outside the content or pressing Escape
    window.addEventListener('click', function(event) {
        if (event.target.classList.contains('modal')) {
            closeModal(event.target.id);
        }
    });

    // Close with Escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });

    // Function to open the property details modal
    function viewPropertyDetails(property, images) {
        const modal = document.getElementById('propertyModal');
        const modalContent = document.getElementById('propertyModalContent');
        
        // Format amenities
        const amenities = property.amenities ? property.amenities.split(',').map(a => a.trim()) : [];
        const amenitiesHtml = amenities.length > 0 
            ? `<div class="amenities-grid">${amenities.map(a => `<div class="amenity-tag">${a}</div>`).join('')}</div>`
            : '<p>No amenities listed</p>';
        
        // Format images
        const mainImage = images && images.length > 0 ? images[0] : (property.image_url || '../assets/placeholder.jpg');
        const thumbnailsHtml = images && images.length > 1 
            ? `<div class="property-thumbnails">${images.map(img => 
                `<img src="../${img}" class="property-thumbnail" onclick="changeMainImage(this, '${img}')">`
              ).join('')}</div>`
            : '';
        
        // Set the modal content
        modalContent.innerHTML = `
            <div class="property-details-grid">
                <div class="property-gallery">
                    <img id="mainPropertyImage" src="../${mainImage}" class="property-main-image" alt="${property.name}">
                    ${thumbnailsHtml}
                </div>
                <div class="property-info">
                    <h3>${property.name}</h3>
                    <div class="property-meta">
                        <span><i class="fas fa-map-marker-alt"></i> ${property.location}</span>
                        <span><i class="fas fa-home"></i> ${property.property_type || 'Property'}</span>
                    </div>
                    <div class="property-price">₱${parseFloat(property.price_per_night).toLocaleString('en-US', {minimumFractionDigits: 2})} <small>per night</small></div>
                    
                    <div class="property-description">
                        <h4>About this property</h4>
                        <p>${property.description || 'No description available.'}</p>
                    </div>
                    
                    <div class="property-amenities-section">
                        <h4>Amenities</h4>
                        ${amenitiesHtml}
                    </div>
                    
                    <div class="booking-form-section" style="margin-top: 2rem;">
                        <h4>Book your stay</h4>
                        <form method="post" action="../tourist_book.php" class="booking-form">
                            <input type="hidden" name="property_id" value="${property.id}">
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                                <label>Check-in
                                    <input type="date" name="check_in" value="<?= htmlspecialchars($prefillCheckIn) ?>" required>
                                </label>
                                <label>Check-out
                                    <input type="date" name="check_out" value="<?= htmlspecialchars($prefillCheckOut) ?>" required>
                                </label>
                                <label>Time-in
                                    <input type="time" name="time_in" value="<?= htmlspecialchars($prefillTimeIn) ?>">
                                </label>
                                <label>Time-out
                                    <input type="time" name="time_out" value="<?= htmlspecialchars($prefillTimeOut) ?>">
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary" style="margin-top: 1rem; width: 100%;">
                                Book Now
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        `;
        
        // Show the modal
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    }

    // Function to close the modal
    function closeModal(modalId) {
        const modal = document.getElementById(modalId || 'propertyModal');
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
    }

    // Function to change the main image when clicking on thumbnails
    function changeMainImage(thumbnail, newSrc) {
        document.getElementById('mainPropertyImage').src = '../' + newSrc;
        // Update active thumbnail
        document.querySelectorAll('.property-thumbnail').forEach(img => {
            img.style.border = '2px solid transparent';
        });
        thumbnail.style.border = '2px solid #1EB2A6';
    }

    // Handle thumbnail borders
    document.querySelectorAll('.property-thumbnail').forEach(img => {
        img.addEventListener('click', function() {
            document.querySelectorAll('.property-thumbnail').forEach(i => {
                i.style.border = '2px solid transparent';
            });
            this.style.border = '2px solid #1EB2A6';
        });
    });
</script>

</body>
</html>