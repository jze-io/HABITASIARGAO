<?php
session_start();
require_once __DIR__ . '/config/db_connect.php';

$ownerId = (int)($_GET['owner_id'] ?? 0);
if ($ownerId <= 0) {
    header('Location: index.php');
    exit;
}

// Basic owner info with extended profile
$ownerStmt = $pdo->prepare('
    SELECT u.id, u.name, u.email, u.created_at,
           op.full_name, op.display_name, op.profile_picture,
           op.mobile_number, op.mobile_notes, op.languages_spoken,
           op.short_bio, op.is_verified
    FROM users u
    LEFT JOIN owner_profiles op ON op.user_id = u.id
    WHERE u.id = ? AND u.role = "owner"
');
$ownerStmt->execute([$ownerId]);
$owner = $ownerStmt->fetch();

if (!$owner) {
    header('Location: index.php');
    exit;
}

// Aggregate rating across all properties of this owner
$ratingStmt = $pdo->prepare("\n    SELECT AVG(r.rating) AS avg_rating, COUNT(r.id) AS rating_count\n    FROM reviews r\n    JOIN properties p ON r.property_id = p.id\n    WHERE p.owner_id = :owner_id\n");
$ratingStmt->execute([':owner_id' => $ownerId]);
$rating = $ratingStmt->fetch();

// Individual reviews with property names
$reviewsStmt = $pdo->prepare("\n    SELECT r.rating, r.comment, r.created_at,\n           p.name AS property_name, u.name AS guest_name\n    FROM reviews r\n    JOIN properties p ON r.property_id = p.id\n    JOIN users u ON r.user_id = u.id\n    WHERE p.owner_id = :owner_id\n    ORDER BY r.created_at DESC\n");
$reviewsStmt->execute([':owner_id' => $ownerId]);
$reviews = $reviewsStmt->fetchAll();

// Owner properties
$propsStmt = $pdo->prepare("\n    SELECT id, name, location, price_per_night, latitude, longitude\n    FROM properties\n    WHERE owner_id = :owner_id AND status = 'approved'\n    ORDER BY created_at DESC\n");
$propsStmt->execute([':owner_id' => $ownerId]);
$properties = $propsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Owner Profile | <?= htmlspecialchars($owner['name']) ?> | HabitaSiargao</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="dashboard tourist-dashboard">
<header class="topbar">
    <h1>HabitaSiargao</h1>
    <nav>
        <a href="index.php">Home</a>
        <a href="auth/login.php">Login</a>
        <a href="auth/signup.php">Sign up</a>
    </nav>
</header>

<main class="dashboard-content">
    <section class="panel">
        <h2>Owner profile</h2>
        <?php if (!empty($owner['profile_picture'])): ?>
            <p>
                <img src="<?= htmlspecialchars($owner['profile_picture']) ?>" alt="Owner profile picture" style="width:96px; height:96px; object-fit:cover; border-radius:50%;">
            </p>
        <?php endif; ?>
        <p><strong>Name:</strong>
            <?= htmlspecialchars($owner['display_name'] ?: ($owner['full_name'] ?: $owner['name'])) ?>
        </p>
        <p><strong>Member since:</strong> <?= htmlspecialchars(substr($owner['created_at'], 0, 10)) ?></p>
        <?php if (!empty($owner['languages_spoken'])): ?>
            <p><strong>Languages:</strong> <?= htmlspecialchars($owner['languages_spoken']) ?></p>
        <?php endif; ?>
        <?php if (!empty($owner['mobile_number'])): ?>
            <p><strong>Contact:</strong> <?= htmlspecialchars($owner['mobile_number']) ?>
                <?php if (!empty($owner['mobile_notes'])): ?>
                    <span style="font-size:0.85rem; color:#555;">(<?= htmlspecialchars($owner['mobile_notes']) ?>)</span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if (!empty($owner['short_bio'])): ?>
            <p><strong>About the host:</strong><br><?= nl2br(htmlspecialchars($owner['short_bio'])) ?></p>
        <?php endif; ?>
        <p>
            <?php if (!empty($owner['is_verified']) && (int)$owner['is_verified'] === 1): ?>
                <span class="badge" style="background-color:#198754; color:#fff;">Verified host</span>
            <?php else: ?>
                <span class="badge" style="background-color:#6c757d; color:#fff;">Verification pending</span>
            <?php endif; ?>
        </p>
        <?php if (!empty($rating) && $rating['rating_count'] > 0): ?>
            <p class="property-rating">
                <span class="rating-stars"><?php
                    $stars = (int)round($rating['avg_rating']);
                    echo str_repeat('★', max(1, min($stars, 5)));
                ?></span>
                <span class="rating-number"><?= number_format($rating['avg_rating'], 2) ?></span>
                <span class="rating-count">(<?= (int)$rating['rating_count'] ?> reviews)</span>
            </p>
        <?php else: ?>
            <p>No reviews yet for this owner.</p>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Listings by this owner</h2>
        <div class="property-grid">
            <?php
            $locationCoords = [
                'General Luna' => ['lat' => 9.7895, 'lng' => 126.1651],
                'Cloud 9'      => ['lat' => 9.8021, 'lng' => 126.1722],
                'Pacifico'     => ['lat' => 9.9604, 'lng' => 126.2182],
                'Pilar'        => ['lat' => 9.8552, 'lng' => 126.0578],
                'Dapa'         => ['lat' => 9.7599, 'lng' => 126.0468],
                'Other'        => ['lat' => 9.8486, 'lng' => 126.0458],
            ];
            ?>
            <?php foreach ($properties as $p): ?>
                <?php
                $lat = null;
                $lng = null;
                if ($p['latitude'] !== null && $p['longitude'] !== null) {
                    $lat = (float)$p['latitude'];
                    $lng = (float)$p['longitude'];
                } elseif (isset($locationCoords[$p['location']])) {
                    $lat = $locationCoords[$p['location']]['lat'];
                    $lng = $locationCoords[$p['location']]['lng'];
                }

                $mapsUrl = null;
                if ($lat !== null && $lng !== null) {
                    $mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' .
                        rawurlencode($lat . ',' . $lng);
                }
                ?>
                <article class="property-card">
                    <div class="property-body">
                        <h3><?= htmlspecialchars($p['name']) ?></h3>
                        <p class="property-location"><?= htmlspecialchars($p['location']) ?></p>
                        <p class="property-price">₱<?= number_format($p['price_per_night'], 2) ?> / night</p>
                        <?php if ($mapsUrl): ?>
                            <p style="font-size:0.85rem; margin-top:0.2rem;">
                                <a href="<?= htmlspecialchars($mapsUrl) ?>" target="_blank" rel="noopener" style="color:#1a73e8;">
                                    Open directions in Google Maps
                                </a>
                            </p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (empty($properties)): ?>
                <p>This owner has no approved listings yet.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <h2>Guest reviews</h2>
        <?php if (!empty($reviews)): ?>
            <?php foreach ($reviews as $r): ?>
                <div class="review-item">
                    <p class="property-rating">
                        <span class="rating-stars"><?= str_repeat('★', (int)$r['rating']) ?></span>
                        <span class="rating-number"><?= number_format($r['rating'], 1) ?></span>
                        <span class="rating-count">· <?= htmlspecialchars($r['guest_name']) ?></span>
                    </p>
                    <p><strong><?= htmlspecialchars($r['property_name']) ?></strong></p>
                    <?php if (trim($r['comment']) !== ''): ?>
                        <p><?= nl2br(htmlspecialchars($r['comment'])) ?></p>
                    <?php endif; ?>
                    <hr>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p>No guest reviews yet for this owner.</p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>