<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db_connect.php';

if ($_SESSION['role'] !== 'owner') {
    header('Location: tourist_dashboard.php');
    exit;
}

$ownerId = $_SESSION['user_id'];

$profileStmt = $pdo->prepare('SELECT is_verified FROM owner_profiles WHERE user_id = ?');
$profileStmt->execute([$ownerId]);
$profileRow = $profileStmt->fetch();
$isVerifiedOwner = $profileRow && (int)$profileRow['is_verified'] === 1;

$earnStmt = $pdo->prepare("
    SELECT 
        COALESCE(SUM(CASE WHEN b.downpayment_amount IS NOT NULL AND b.downpayment_amount > 0 
                     THEN b.downpayment_amount 
                     ELSE b.total_price * 0.3 END), 0) AS earnings
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    WHERE p.owner_id = ? AND b.status='confirmed' AND b.payment_status != 'unpaid'
");
$earnStmt->execute([$ownerId]);
$earnings = $earnStmt->fetch()['earnings'] ?? 0;

$bookingsStmt = $pdo->prepare("
    SELECT 
        b.*, 
        p.name AS property_name, 
        u.name AS guest_name,
        CASE 
            WHEN b.downpayment_amount IS NOT NULL AND b.downpayment_amount > 0 
            THEN b.downpayment_amount 
            ELSE ROUND(b.total_price * 0.3, 2) 
        END AS calculated_downpayment
    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    JOIN users u ON b.user_id = u.id
    WHERE p.owner_id = ?
    ORDER BY b.created_at DESC
");
$bookingsStmt->execute([$ownerId]);
$bookings = $bookingsStmt->fetchAll();

// Fetch owner's properties with status and images
$propertiesStmt = $pdo->prepare("
    SELECT 
        p.id, 
        p.name, 
        p.status, 
        p.description,
        p.location,
        p.price_per_night,
        p.amenities,
        p.created_at,
        GROUP_CONCAT(pi.image_path) as images
    FROM properties p
    LEFT JOIN property_images pi ON p.id = pi.property_id
    WHERE p.owner_id = ? 
    GROUP BY p.id
    ORDER BY p.created_at DESC
");
$propertiesStmt->execute([$ownerId]);
$properties = $propertiesStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Owner Dashboard | HabitaSiargao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .dashboard-header {
            background: linear-gradient(135deg, var(--teal), var(--teal-dark));
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .logo-container {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .logo {
            height: 30px;
            width: auto;
            filter: brightness(0) invert(1);
        }
        
        .dashboard-header h1 {
            margin: 0;
            font-weight: 600;
            font-size: 1.25rem;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: px;
            font-family: 'Arial', sans-serif;
            line-height: 1;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .dashboard-header h1 .teal-text {
            color: #003d39;
            font-weight: 700;
        }
        
        .user-nav {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        
        .user-nav a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            background-color: rgba(255, 255, 255, 0.1);
        }
        
        .user-nav a:hover {
            background-color: rgba(255, 255, 255, 0.2);
            transform: translateY(-2px);
        }
        
        .user-name {
            font-weight: 600;
            color: #fff;
            background-color: rgba(255, 255, 255, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .dashboard-content {
            padding: 2rem;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border-left: 4px solid #1a6d6d;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
        }
        
        .card h2, .section-title {
            margin-top: 0;
            color: #333;
            font-size: 1.2rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .card h2 i, .section-title i {
            color: #1a6d6d;
            font-size: 1.1em;
        }
        
        .card p {
            font-size: 1.8rem;
            font-weight: 600;
            color: #1a6d6d;
            margin: 0;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
        }
        
        .alert-error {
            background-color: #ffebee;
            border-left: 4px solid #f44336;
            color: #c62828;
        }
        
        /* Table Styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            table-layout: auto;
            word-wrap: break-word;
        }
        
        table th, table td {
            padding: 0.8rem 0.5rem;
            text-align: left;
            vertical-align: middle;
            line-height: 1.4;
            white-space: normal;
            word-break: break-word;
            max-width: 150px;
        }
        
        /* Make the table cells more flexible */
        table th:first-child, table td:first-child {
            min-width: 150px;
            max-width: 200px;
            padding-left: 0.5rem;
        }
        
        table th:nth-child(2), table td:nth-child(2) {
            min-width: 100px;
            max-width: 150px;
        }
        
        table th:nth-child(3), table td:nth-child(3),
        table th:nth-child(4), table td:nth-child(4) {
            min-width: 80px;
            max-width: 100px;
        }
        
        table th:nth-child(5), table td:nth-child(5) {
            min-width: 100px;
            max-width: 150px;
        }
        
        table th:nth-child(6), table td:nth-child(6) {
            min-width: 100px;
            max-width: 120px;
        }
        
        table th:nth-child(7), table td:nth-child(7),
        table th:nth-child(8), table td:nth-child(8) {
            min-width: 80px;
            max-width: 120px;
        }
        
        table th:last-child, table td:last-child {
            min-width: 100px;
            max-width: 150px;
            padding-right: 0.5rem;
        }
        
        th {
            background-color: #f5f5f5;
            padding: 0.8rem 0.5rem;
            text-align: left;
            font-weight: 600;
            color: #1a6d6d;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            white-space: normal;
            vertical-align: middle;
            word-break: break-word;
        }
        
        th i {
            margin-right: 6px;
            font-size: 0.9em;
            opacity: 0.8;
        }
        
        th:first-child {
            border-top-left-radius: 8px;
            border-bottom-left-radius: 8px;
        }
        
        th:last-child {
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
        }
        
        td {
            padding: 0.8rem 0.5rem;
            background-color: white;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
            font-size: 0.9rem;
        }
        
        tr:last-child td {
            border-bottom: none;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #333;
        }
        
        .amenities-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 0.75rem;
            margin-top: 0.5rem;
        }
        
        .amenity-option {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem;
            background: #f8f9fa;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .amenity-option:hover {
            background: #e9ecef;
        }
        
        .amenity-option input[type="checkbox"] {
            margin: 0;
            width: 1.1em;
            height: 1.1em;
            cursor: pointer;
        }
        
        .badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 500;
            text-transform: capitalize;
        }
        
        .btn-small {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            border-radius: 4px;
            margin: 0 0.3rem;
            transition: all 0.2s ease;
        }
        
        .btn-danger {
            background-color: #f44336;
            color: white;
            border: 1px solid #d32f2f;
        }
        
        .btn-danger:hover {
            background-color: #d32f2f;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 500;
            text-transform: capitalize;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        
        .status-approved {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-rejected {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        /* Property Details Modal */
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
        }
        
        .modal-content {
            background-color: white;
            margin: 2rem auto;
            padding: 2rem;
            border-radius: 8px;
            max-width: 800px;
            width: 90%;
            position: relative;
        }
        
        .close-modal {
            position: absolute;
            top: 1rem;
            right: 1.5rem;
            font-size: 1.5rem;
            cursor: pointer;
            color: #666;
        }
        
        .property-images {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }
        
        .property-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 4px;
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        
        .property-image:hover {
            transform: scale(1.05);
        }
        
        .property-details {
            margin: 1.5rem 0;
        }
        
        .property-details h3 {
            color: #1a6d6d;
            margin-top: 1.5rem;
            border-bottom: 1px solid #eee;
            padding-bottom: 0.5rem;
        }
        
        .property-info {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 0.75rem;
            border-radius: 4px;
        }
        
        .info-item .label {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        
        .info-item .value {
            font-weight: 500;
            color: #333;
        }
        
        .btn-view-details {
            background-color: #1a6d6d;
            color: white;
            border: none;
            padding: 0.4rem 0.8rem;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: background-color 0.3s;
        }
        
        .btn-view-details:hover {
            background-color: #145454;
        }
        
        .amenity-tag {
            display: inline-block;
            background-color: #e9f5f5;
            color: #1a6d6d;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.85rem;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
            border: 1px solid #c1e0e0;
        }
        
        .property-images {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }
        
        .property-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 4px;
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        
        .property-image:hover {
            transform: scale(1.05);
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 0.75rem;
            border-radius: 4px;
            margin-bottom: 0.5rem;
        }
        
        .info-item .label {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        
        .info-item .value {
            font-weight: 500;
            color: #333;
        }
    </style>
</head>
<body class="dashboard owner-dashboard">
<header class="dashboard-header">
    <div class="logo-container">
        <img src="../logo.png" alt="HabitaSiargao Logo" class="logo">
        <h1>HABITA<span class="teal-text">SIARGAO</span></h1>
    </div>
    <nav class="user-nav">
        <a href="../owner_edit_profile.php"><i class="fas fa-user-edit"></i> Edit Profile</a>
        <span class="user-name"><?= htmlspecialchars($_SESSION['name']) ?></span>
        <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </nav>
</header>

<main class="dashboard-content">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <?= $_SESSION['success_message'] ?>
            <?php unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($_GET['verify_required'])): ?>
        <section class="panel">
            <div class="alert alert-error">
                <p>You must have a <strong>verified owner profile</strong> before you can add a property. Please complete your details on the Edit Profile page and wait for admin approval.</p>
            </div>
        </section>
    <?php endif; ?>
    <section class="cards">
        <div class="card">
            <h2><i class="fas fa-coins"></i> Total Earnings</h2>
            <p>₱<?= number_format($earnings, 2) ?></p>
        </div>
    </section>

    <section class="panel">
        <h2 class="section-title"><i class="fas fa-plus-circle"></i> Add Property</h2>
        <?php if (!$isVerifiedOwner): ?>
            <p>You need a <strong>verified owner profile</strong> before you can add rooms or listings.<br>
            Please <a href="../owner_edit_profile.php">complete your owner profile</a> and wait for admin approval.</p>
        <?php else: ?>
        <form method="post" action="../owner_add_property.php" enctype="multipart/form-data" class="grid-2">
            <label>Name
                <input type="text" name="name" required>
            </label>
            <label>Location
                <select name="location" required>
                    <option value="General Luna">General Luna</option>
                    <option value="Cloud 9">Cloud 9</option>
                    <option value="Pacifico">Pacifico</option>
                    <option value="Pilar">Pilar</option>
                    <option value="Dapa">Dapa</option>
                    <option value="Other">Other</option>
                </select>
            </label>
            <label>Price per Night (₱)
                <input type="number" step="0.01" name="price_per_night" required>
            </label>
            <div class="form-group">
                <label>Amenities</label>
                <div class="amenities-grid">
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="WiFi">
                        <span>WiFi</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Air Conditioning">
                        <span>Air Conditioning</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Swimming Pool">
                        <span>Swimming Pool</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Parking">
                        <span>Parking</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Kitchen">
                        <span>Kitchen</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="TV">
                        <span>TV</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Hot Shower">
                        <span>Hot Shower</span>
                    </label>
                    <label class="amenity-option">
                        <input type="checkbox" name="amenities[]" value="Beach Access">
                        <span>Beach Access</span>
                    </label>
                </div>
            </div>
            <label>Description
                <textarea name="description" rows="4"></textarea>
            </label>
            <label>Latitude (optional)
                <input type="number" step="0.0000001" name="latitude" placeholder="e.g. 9.7895000">
            </label>
            <label>Longitude (optional)
                <input type="number" step="0.0000001" name="longitude" placeholder="e.g. 126.1651000">
            </label>
            <div class="form-group">
                <label>Property Images (Max 5 images)</label>
                <div id="image-upload-container">
                    <div class="image-upload-field">
                        <input type="file" name="property_images[]" accept="image/*" required>
                    </div>
                </div>
                <button type="button" id="add-more-images" class="btn-secondary" style="margin-top: 0.5rem;">
                    <i class="fas fa-plus"></i> Add Another Image
                </button>
            </div>
            <button type="submit" class="btn-primary span-2">Submit for Approval</button>
        </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2 class="section-title"><i class="fas fa-home"></i> My Properties</h2>
        <table>
            <thead>
                <tr>
                    <th>Property Name</th>
                    <th>Status</th>
                    <th>Date Submitted</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($properties)): ?>
                    <tr>
                        <td colspan="3" style="text-align: center;">No properties submitted yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($properties as $property): ?>
                        <tr>
                            <td><?= htmlspecialchars($property['name']) ?></td>
                            <td>
                                <span class="status-badge status-<?= strtolower($property['status']) ?>">
                                    <?= htmlspecialchars(ucfirst($property['status'])) ?>
                                </span>
                            </td>
                            <td><?= date('M d, Y', strtotime($property['created_at'])) ?></td>
                            <td>
                                <button class="btn-view-details" onclick="viewPropertyDetails(<?= htmlspecialchars(json_encode($property)) ?>, '<?= htmlspecialchars($property['images']) ?>')">
                                    View Details
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="panel">
        <h2 class="section-title"><i class="fas fa-calendar-alt"></i> Manage Bookings</h2>
        <table>
            <thead>
                <tr>
                    <th><i class="fas fa-home"></i> Property</th>
                    <th><i class="fas fa-user"></i> Guest</th>
                    <th><i class="fas fa-sign-in-alt"></i> Check-in</th>
                    <th><i class="fas fa-sign-out-alt"></i> Check-out</th>
                    <th><i class="far fa-clock"></i> Time</th>
                    <th><i class="fas fa-info-circle"></i> Status</th>
                    <th><i class="fas fa-money-bill"></i> Total Price</th>
                    <th><i class="fas fa-money-bill-wave"></i> Downpayment</th>
                    <th><i class="fas fa-check-circle"></i> Payment Status</th>
                    <th><i class="fas fa-cog"></i> Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $b): ?>
                <tr>
                    <td><?= htmlspecialchars($b['property_name']) ?></td>
                    <td><?= htmlspecialchars($b['guest_name']) ?></td>
                    <td><?= htmlspecialchars($b['check_in']) ?></td>
                    <td><?= htmlspecialchars($b['check_out']) ?></td>
                    <td><?= htmlspecialchars(trim(($b['time_in'] ?? '') . ' - ' . ($b['time_out'] ?? ''))) ?></td>
                    <td><?= htmlspecialchars($b['status']) ?></td>
                    <td>₱<?= number_format($b['total_price'], 2) ?></td>
                    <td>₱<?= number_format($b['calculated_downpayment'], 2) ?></td>
                    <td>
                        <?php if (($b['payment_status'] ?? 'unpaid') === 'partially_paid'): ?>
                            <span class="status-badge status-active" style="background-color: #4CAF50;">
                                <i class="fas fa-check-circle"></i> Paid
                            </span>
                        <?php else: ?>
                            <span class="status-badge status-pending" style="background-color: #ff9800;">
                                <i class="fas fa-clock"></i> Pending
                            </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($b['status'] === 'pending'): ?>
                            <form method="post" action="../owner_update_booking.php" class="inline-form">
                                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                <button type="submit" name="action" value="accept" class="btn-small">Accept</button>
                                <button type="submit" name="action" value="reject" class="btn-danger btn-small">Reject</button>
                            </form>
                        <?php else: ?>
                            <span class="badge"><?= htmlspecialchars($b['status']) ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const imageContainer = document.getElementById('image-upload-container');
    const addButton = document.getElementById('add-more-images');
    const maxImages = 5;

    // Function to add a new image upload field
    function addImageField() {
        const imageFields = imageContainer.querySelectorAll('.image-upload-field');
        if (imageFields.length < maxImages) {
            const newField = document.createElement('div');
            newField.className = 'image-upload-field';
            newField.innerHTML = `
                <div style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.5rem;">
                    <input type="file" name="property_images[]" accept="image/*" required>
                    <button type="button" class="remove-image" style="color: #f44336; background: none; border: none; cursor: pointer;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            imageContainer.appendChild(newField);

            // Add event listener to the new remove button
            newField.querySelector('.remove-image').addEventListener('click', function() {
                imageContainer.removeChild(newField);
                updateAddButtonVisibility();
            });

            updateAddButtonVisibility();
        }
    }

    // Function to update the visibility of the add button
    function updateAddButtonVisibility() {
        const imageFields = imageContainer.querySelectorAll('.image-upload-field');
        addButton.style.display = imageFields.length >= maxImages ? 'none' : 'inline-flex';
    }

    // Initialize the first image field
    if (imageContainer.children.length === 0) {
        addImageField();
    }

    // Add event listener to the add button
    addButton.addEventListener('click', addImageField);

    // Add event listeners to existing remove buttons (if any)
    document.querySelectorAll('.remove-image').forEach(button => {
        button.addEventListener('click', function() {
            this.closest('.image-upload-field').remove();
            updateAddButtonVisibility();
        });
    });

    // Update button visibility on page load
    updateAddButtonVisibility();
    
    // Initialize image preview modals
    document.querySelectorAll('.property-image').forEach(img => {
        img.addEventListener('click', function() {
            const modal = document.createElement('div');
            modal.style.position = 'fixed';
            modal.style.top = '0';
            modal.style.left = '0';
            modal.style.width = '100%';
            modal.style.height = '100%';
            modal.style.backgroundColor = 'rgba(0,0,0,0.9)';
            modal.style.display = 'flex';
            modal.style.justifyContent = 'center';
            modal.style.alignItems = 'center';
            modal.style.zIndex = '2000';
            modal.style.cursor = 'zoom-out';
            
            const imgElement = document.createElement('img');
            imgElement.src = this.src;
            imgElement.style.maxWidth = '90%';
            imgElement.style.maxHeight = '90%';
            imgElement.style.objectFit = 'contain';
            
            modal.appendChild(imgElement);
            document.body.appendChild(modal);
            
            modal.addEventListener('click', function() {
                document.body.removeChild(modal);
            });
        });
    });
});

// Global function to view property details
function viewPropertyDetails(property, images) {
    const modal = document.createElement('div');
    modal.className = 'modal';
    modal.id = 'propertyModal';
    
    // Parse the images string into an array
    const imageArray = images ? images.split(',') : [];
    
    // Format amenities for display
    const amenities = property.amenities ? property.amenities.split(',').map(a => `<span class="amenity-tag">${a.trim()}</span>`).join('') : 'No amenities listed';
    
    modal.innerHTML = `
        <div class="modal-content">
            <span class="close-modal" onclick="document.getElementById('propertyModal').remove()">&times;</span>
            <h2>${property.name}</h2>
            <div class="property-details">
                <div class="property-info">
                    <div class="info-item">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge status-${property.status.toLowerCase()}">
                                ${property.status.charAt(0).toUpperCase() + property.status.slice(1)}
                            </span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="label">Location</div>
                        <div class="value">${property.location || 'Not specified'}</div>
                    </div>
                    <div class="info-item">
                        <div class="label">Price per Night</div>
                        <div class="value">₱${parseFloat(property.price_per_night).toLocaleString('en-US', {minimumFractionDigits: 2})}</div>
                    </div>
                    <div class="info-item">
                        <div class="label">Date Submitted</div>
                        <div class="value">${new Date(property.created_at).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })}</div>
                    </div>
                </div>
                
                <h3>Description</h3>
                <p>${property.description || 'No description provided.'}</p>
                
                <h3>Amenities</h3>
                <div class="amenities-list" style="display: flex; flex-wrap: wrap; gap: 0.5rem; margin: 1rem 0;">
                    ${amenities}
                </div>
                
                <h3>Images</h3>
                <div class="property-images">
                    ${imageArray.length > 0 ? 
                        imageArray.map(img => 
                            `<img src="../${img.trim()}" alt="Property Image" class="property-image">`
                        ).join('') : 
                        '<p>No images available</p>'
                    }
                </div>
            </div>
        </div>
    `;
    
    document.body.appendChild(modal);
    
    // Close modal when clicking outside the content
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            document.body.removeChild(modal);
        }
    });
    
    // Add click handlers for the images in the modal
    setTimeout(() => {
        document.querySelectorAll('#propertyModal .property-image').forEach(img => {
            img.addEventListener('click', function(e) {
                e.stopPropagation();
                const fullscreen = document.createElement('div');
                fullscreen.style.position = 'fixed';
                fullscreen.style.top = '0';
                fullscreen.style.left = '0';
                fullscreen.style.width = '100%';
                fullscreen.style.height = '100%';
                fullscreen.style.backgroundColor = 'rgba(0,0,0,0.9)';
                fullscreen.style.display = 'flex';
                fullscreen.style.justifyContent = 'center';
                fullscreen.style.alignItems = 'center';
                fullscreen.style.zIndex = '2000';
                fullscreen.style.cursor = 'zoom-out';
                
                const imgElement = document.createElement('img');
                imgElement.src = this.src;
                imgElement.style.maxWidth = '90%';
                imgElement.style.maxHeight = '90%';
                imgElement.style.objectFit = 'contain';
                
                fullscreen.appendChild(imgElement);
                document.body.appendChild(fullscreen);
                
                fullscreen.addEventListener('click', function() {
                    document.body.removeChild(fullscreen);
                });
            });
        });
    }, 100);
}
</script>

</body>
</html>