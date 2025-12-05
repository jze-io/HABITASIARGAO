<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db_connect.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: tourist_dashboard.php');
    exit;
}

$totalUsersStmt = $pdo->query('SELECT COUNT(*) AS c FROM users');
$totalUsers = $totalUsersStmt->fetch()['c'] ?? 0;

$activeListingsStmt = $pdo->query("SELECT COUNT(*) AS c FROM properties WHERE status='approved'");
$activeListings = $activeListingsStmt->fetch()['c'] ?? 0;

// Get pending properties
$pendingStmt = $pdo->query("
    SELECT 
        p.id, 
        p.name, 
        p.description, 
        p.location, 
        p.amenities,
        p.image_url,
        p.price_per_night,
        p.status,
        u.name AS owner_name,
        u.email AS owner_email,
        op.mobile_number AS owner_phone
    FROM properties p
    JOIN users u ON p.owner_id = u.id
    LEFT JOIN owner_profiles op ON u.id = op.user_id
    WHERE p.status = 'pending'
    ORDER BY p.created_at DESC
");
$pendingProperties = $pendingStmt->fetchAll();

// Get rejected properties
$rejectedStmt = $pdo->query("
    SELECT 
        p.id, 
        p.name, 
        p.description, 
        p.location, 
        p.amenities,
        p.image_url,
        p.price_per_night,
        p.status,
        p.created_at,
        u.name AS owner_name,
        u.email AS owner_email,
        op.mobile_number AS owner_phone
    FROM properties p
    JOIN users u ON p.owner_id = u.id
    LEFT JOIN owner_profiles op ON u.id = op.user_id
    WHERE p.status = 'rejected'
    ORDER BY p.created_at DESC
    LIMIT 10
");
$rejectedProperties = $rejectedStmt->fetchAll();

$usersStmt = $pdo->query('SELECT id, name, email, role FROM users ORDER BY created_at DESC');
$users = $usersStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard | HabitaSiargao</title>
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="dashboard admin-dashboard">
<header class="main-header">
    <div class="logo">
        <img src="../logo.png" alt="Habita Siargao Logo" class="logo-img">
        <div class="logo-text">
            <span class="logo-bold">HABITA</span>
            <span class="logo-light">SIARGAO</span>
        </div>
    </div>
    <nav class="main-nav">
        <div class="user-dropdown">
            <span class="user-name"><?= htmlspecialchars($_SESSION['name']) ?></span>
            <div class="dropdown-content">
                <a href="../admin_owner_verification.php"><i class="fas fa-user-check"></i> Owner Verification</a>
                <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>
</header>

<main class="dashboard-content">
    <section class="cards">
        <div class="card">
            <h2><i class="fas fa-users"></i> Total Users</h2>
            <p><?= (int)$totalUsers ?></p>
        </div>
        <div class="card">
            <h2><i class="fas fa-home"></i> Active Listings</h2>
            <p><?= (int)$activeListings ?></p>
        </div>
        <div class="card">
            <h2><i class="fas fa-clock"></i> Pending Approvals</h2>
            <p><?= count($pendingProperties) ?></p>
        </div>
    </section>

    <!-- Pending Properties Section -->
    <section class="panel">
        <h2><i class="fas fa-clock"></i> Pending Property Approvals (<?= count($pendingProperties) ?>)</h2>
        <?php if (count($pendingProperties) > 0): ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-home"></i> Property</th>
                        <th><i class="fas fa-info-circle"></i> Details</th>
                        <th><i class="fas fa-user"></i> Owner</th>
                        <th><i class="fas fa-cog"></i> Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pendingProperties as $prop): 
                    $amenities = !empty($prop['amenities']) ? json_decode($prop['amenities'], true) : [];
                    $imageUrl = !empty($prop['image_url']) ? $prop['image_url'] : 'images/default-property.jpg';
                ?>
                    <tr>
                        <td>
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <strong><?= htmlspecialchars($prop['name']) ?></strong>
                                <span class="status-badge <?= htmlspecialchars($prop['status']) ?>">
                                    <i class="fas <?= $prop['status'] === 'pending' ? 'fa-clock' : ($prop['status'] === 'approved' ? 'fa-check' : 'fa-times') ?>"></i>
                                    <?= ucfirst(htmlspecialchars($prop['status'])) ?>
                                </span>
                            </div>
                            <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($prop['name']) ?>" style="max-width: 150px; max-height: 100px; object-fit: cover; border-radius: 4px; margin-top: 5px;">
                        </td>
                        <td>
                            <button class="btn-small view-details" data-prop-id="<?= (int)$prop['id'] ?>">
                                <i class="fas fa-eye"></i> View Details
                            </button>
                        </td>
                        <td>
                            <?= htmlspecialchars($prop['owner_name']) ?><br>
                            <small><?= htmlspecialchars($prop['owner_email']) ?></small>
                            <?php if (!empty($prop['owner_phone'])): ?>
                                <br><small><?= htmlspecialchars($prop['owner_phone']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display: flex; gap: 5px;">
                                <form method="post" action="../admin_approve_property.php" style="margin: 0;">
                                    <input type="hidden" name="property_id" value="<?= (int)$prop['id'] ?>">
                                    <button type="submit" class="btn-small" style="background-color: #4CAF50;">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                </form>
                                <form method="post" action="../admin_reject_property.php" style="margin: 0;">
                                    <input type="hidden" name="property_id" value="<?= (int)$prop['id'] ?>">
                                    <button type="submit" class="btn-small" style="background-color: #dc3545;" 
                                            onclick="return confirm('Are you sure you want to reject this property? The property will be marked as rejected.');">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <!-- Property Details Modal -->
                    <div id="property-details-<?= (int)$prop['id'] ?>" class="modal">
                        <div class="modal-content">
                            <span class="close-modal" data-modal-id="property-details-<?= (int)$prop['id'] ?>">&times;</span>
                            <h3><?= htmlspecialchars($prop['name']) ?></h3>
                            
                            <!-- Property Image -->
                            <div class="property-image" style="margin: 15px 0;">
                                <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($prop['name']) ?>" style="max-width: 100%; max-height: 300px; border-radius: 4px; margin-bottom: 10px;">
                            </div>
                            
                            <!-- Property Description -->
                            <div class="property-section">
                                <h4>Description</h4>
                                <p><?= nl2br(htmlspecialchars($prop['description'] ?? 'No description provided.')) ?></p>
                            </div>
                            
                            <!-- Location -->
                            <div class="property-section">
                                <h4>Location</h4>
                                <p>
                                    <strong>Area:</strong> <?= htmlspecialchars($prop['location'] ?? 'Not specified') ?><br>
                                    <?php if (!empty($prop['latitude']) && !empty($prop['longitude'])): ?>
                                        <strong>Coordinates:</strong> <?= htmlspecialchars($prop['latitude']) ?>, <?= htmlspecialchars($prop['longitude']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            
                            <!-- Pricing -->
                            <div class="property-section">
                                <h4>Pricing</h4>
                                <p>
                                    <strong>Price per night:</strong> ₱<?= number_format($prop['price_per_night'] ?? 0, 2) ?>
                                </p>
                            </div>
                            
                            <!-- Amenities -->
                            <?php if (!empty($amenities)): ?>
                                <div class="property-section">
                                    <h4>Amenities</h4>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php foreach ($amenities as $amenity): ?>
                                            <span style="background: #f0f0f0; padding: 4px 8px; border-radius: 12px; font-size: 0.9em;">
                                                <?= htmlspecialchars($amenity) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Owner Information -->
                            <div class="property-section">
                                <h4>Owner Information</h4>
                                <p>
                                    <strong>Name:</strong> <?= htmlspecialchars($prop['owner_name']) ?><br>
                                    <strong>Email:</strong> <?= htmlspecialchars($prop['owner_email']) ?><br>
                                    <?php if (!empty($prop['owner_phone'])): ?>
                                        <strong>Phone:</strong> <?= htmlspecialchars($prop['owner_phone']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p>No pending properties for approval.</p>
        <?php endif; ?>
    </section>

    <!-- Rejected Properties Section -->
    <section class="panel">
        <h2><i class="fas fa-times-circle"></i> Recently Rejected Properties (<?= count($rejectedProperties) ?>)</h2>
        <?php if (count($rejectedProperties) > 0): ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-home"></i> Property</th>
                        <th><i class="fas fa-info-circle"></i> Details</th>
                        <th><i class="fas fa-user"></i> Owner</th>
                        <th><i class="fas fa-clock"></i> Rejected On</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rejectedProperties as $prop): 
                    $amenities = !empty($prop['amenities']) ? json_decode($prop['amenities'], true) : [];
                    $imageUrl = !empty($prop['image_url']) ? $prop['image_url'] : 'images/default-property.jpg';
                    $rejectedDate = !empty($prop['created_at']) ? date('M j, Y g:i A', strtotime($prop['created_at'])) : 'N/A';
                ?>
                    <tr>
                        <td>
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <strong><?= htmlspecialchars($prop['name']) ?></strong>
                                <span class="status-badge <?= htmlspecialchars($prop['status']) ?>">
                                    <i class="fas <?= $prop['status'] === 'pending' ? 'fa-clock' : ($prop['status'] === 'approved' ? 'fa-check' : 'fa-times') ?>"></i>
                                    <?= ucfirst(htmlspecialchars($prop['status'])) ?>
                                </span>
                            </div>
                            <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($prop['name']) ?>" style="max-width: 150px; max-height: 100px; object-fit: cover; border-radius: 4px; margin-top: 5px;">
                        </td>
                        <td>
                            <button class="btn-small view-details" data-prop-id="<?= (int)$prop['id'] ?>">
                                <i class="fas fa-eye"></i> View Details
                            </button>
                        </td>
                        <td>
                            <?= htmlspecialchars($prop['owner_name']) ?><br>
                            <small><?= htmlspecialchars($prop['owner_email']) ?></small>
                            <?php if (!empty($prop['owner_phone'])): ?>
                                <br><small><?= htmlspecialchars($prop['owner_phone']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="status-badge rejected">
                                <i class="fas fa-times-circle"></i> Rejected
                            </span><br>
                            <small><?= $rejectedDate ?></small>
                        </td>
                    </tr>
                    <!-- Property Details Modal -->
                    <div id="property-details-<?= (int)$prop['id'] ?>" class="modal">
                        <div class="modal-content">
                            <span class="close-modal" data-modal-id="property-details-<?= (int)$prop['id'] ?>">&times;</span>
                            <h3><?= htmlspecialchars($prop['name']) ?></h3>
                            
                            <!-- Property Image -->
                            <div class="property-image" style="margin: 15px 0;">
                                <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($prop['name']) ?>" style="max-width: 100%; max-height: 300px; border-radius: 4px; margin-bottom: 10px;">
                            </div>
                            
                            <!-- Property Description -->
                            <div class="property-section">
                                <h4>Description</h4>
                                <p><?= nl2br(htmlspecialchars($prop['description'] ?? 'No description provided.')) ?></p>
                            </div>
                            
                            <!-- Location -->
                            <div class="property-section">
                                <h4>Location</h4>
                                <p>
                                    <strong>Area:</strong> <?= htmlspecialchars($prop['location'] ?? 'Not specified') ?><br>
                                    <?php if (!empty($prop['latitude']) && !empty($prop['longitude'])): ?>
                                        <strong>Coordinates:</strong> <?= htmlspecialchars($prop['latitude']) ?>, <?= htmlspecialchars($prop['longitude']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                            
                            <!-- Pricing -->
                            <div class="property-section">
                                <h4>Pricing</h4>
                                <p>
                                    <strong>Price per night:</strong> ₱<?= number_format($prop['price_per_night'] ?? 0, 2) ?>
                                </p>
                            </div>
                            
                            <!-- Amenities -->
                            <?php if (!empty($amenities)): ?>
                                <div class="property-section">
                                    <h4>Amenities</h4>
                                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                        <?php foreach ($amenities as $amenity): ?>
                                            <span style="background: #f0f0f0; padding: 4px 8px; border-radius: 12px; font-size: 0.9em;">
                                                <?= htmlspecialchars($amenity) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Owner Information -->
                            <div class="property-section">
                                <h4>Owner Information</h4>
                                <p>
                                    <strong>Name:</strong> <?= htmlspecialchars($prop['owner_name']) ?><br>
                                    <strong>Email:</strong> <?= htmlspecialchars($prop['owner_email']) ?><br>
                                    <?php if (!empty($prop['owner_phone'])): ?>
                                        <strong>Phone:</strong> <?= htmlspecialchars($prop['owner_phone']) ?>
                                    <?php endif; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p>No rejected properties.</p>
        <?php endif; ?>
    </section>
    
    <style>
        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.85em;
            font-weight: 500;
            margin: 2px 0;
        }
        
        .status-badge i {
            margin-right: 4px;
        }
        
        .status-badge.rejected {
            background-color: #ffebee;
            color: #c62828;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.7);
            overflow-y: auto;
        }
        
        .modal-content {
            background-color: #fff;
            margin: 5% auto;
            padding: 25px;
            border-radius: 8px;
            width: 80%;
            max-width: 800px;
            position: relative;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }
        
        .close-modal {
            position: absolute;
            right: 20px;
            top: 10px;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            color: #666;
        }
        
        .property-section {
            margin: 20px 0;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 6px;
        }
        
        .property-section h4 {
            margin-top: 0;
            color: #2c3e50;
            border-bottom: 1px solid #eee;
            padding-bottom: 8px;
        }
        
        .btn-danger {
            background-color: #e74c3c !important;
        }
        
        .btn-small {
            padding: 6px 12px;
            font-size: 0.85em;
        }
    </style>
    
    <script>
        // Open modal when View Details button is clicked
        document.querySelectorAll('.view-details').forEach(button => {
            button.addEventListener('click', function() {
                const propId = this.getAttribute('data-prop-id');
                const modal = document.getElementById(`property-details-${propId}`);
                modal.style.display = 'block';
            });
        });
        
        // Close modal when X is clicked
        document.querySelectorAll('.close-modal').forEach(closeBtn => {
            closeBtn.addEventListener('click', function() {
                const modalId = this.getAttribute('data-modal-id');
                document.getElementById(modalId).style.display = 'none';
            });
        });
        
        // Close modal when clicking outside the modal content
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
        
        // Handle reject property button
        document.querySelectorAll('.reject-property').forEach(button => {
            button.addEventListener('click', function() {
                const propId = this.getAttribute('data-prop-id');
                if (confirm('Are you sure you want to reject this property? This action cannot be undone.')) {
                    // You'll need to implement the rejection logic here
                    // For example, you could use fetch() to call a PHP endpoint
                    console.log('Reject property:', propId);
                    // fetch('reject_property.php', {
                    //     method: 'POST',
                    //     body: JSON.stringify({ property_id: propId }),
                    //     headers: {
                    //         'Content-Type': 'application/json'
                    //     }
                    // }).then(response => response.json())
                    //   .then(data => {
                    //       if (data.success) {
                    //           location.reload();
                    //       } else {
                    //           alert('Error rejecting property: ' + (data.message || 'Unknown error'));
                    //       }
                    // });
                }
            });
        });
    </script>

    <section class="panel">
        <h2><i class="fas fa-users-cog"></i> User Management</h2>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-user"></i> Name</th>
                        <th><i class="fas fa-envelope"></i> Email</th>
                        <th><i class="fas fa-user-tag"></i> Role</th>
                        <th><i class="fas fa-cog"></i> Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['name']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><?= htmlspecialchars($u['role']) ?></td>
                        <td>
                            <form method="post" action="../admin_delete_user.php" onsubmit="return confirm('Delete this user? This cannot be undone.');">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" class="btn-danger btn-small">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>