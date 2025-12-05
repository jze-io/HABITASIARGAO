<?php
session_start();
require_once __DIR__ . '/config/db_connect.php';

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: dashboards/admin_dashboard.php');
    } elseif ($_SESSION['role'] === 'owner') {
        header('Location: dashboards/owner_dashboard.php');
    } else {
        header('Location: dashboards/tourist_dashboard.php');
    }
    exit;
}

$location = $_GET['location'] ?? '';
$maxPrice = $_GET['max_price'] ?? '';

$query = "\n    SELECT p.*, u.name AS owner_name,\n           AVG(r.rating) AS avg_rating,\n           COUNT(r.id) AS rating_count,\n           SUM(CASE WHEN b.status = 'confirmed' THEN 1 ELSE 0 END) AS active_bookings\n    FROM properties p\n    JOIN users u ON p.owner_id = u.id\n    LEFT JOIN reviews r ON r.property_id = p.id\n    LEFT JOIN bookings b ON b.property_id = p.id\n    WHERE p.status = 'approved'\n";
$params = [];

if ($location !== '') {
    $query .= ' AND p.location = ?';
    $params[] = $location;
}
if ($maxPrice !== '') {
    $query .= ' AND p.price_per_night <= ?';
    $params[] = $maxPrice;
}

$query .= ' GROUP BY p.id ORDER BY p.created_at DESC LIMIT 12';

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$properties = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>HabitaSiargao | Find Your Island Stay</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
</head>
<body class="homepage">
    <header class="home-topbar">
        <div class="home-logo">Habita<span>Siargao</span></div>
        <div class="home-nav-right">
            <span class="hamburger" id="homeHamburger">
                <span></span>
                <span></span>
                <span></span>
            </span>
            <div class="hamburger-menu" id="homeMenu" hidden>
                <a href="index.php" class="active">Home</a>
                <a href="#about">About Us</a>
                <a href="auth/login.php" class="home-login">Login</a>
                <a href="auth/signup.php" class="home-signup">Sign up</a>
            </div>
        </div>
    </header>

    <section class="home-search-bar">
        <form method="get" class="search-pill">
            <div class="search-segment">
                <span class="search-label">Where</span>
                <input type="text" name="location" list="locations" placeholder="Search destinations" value="<?= htmlspecialchars($location) ?>">
                <datalist id="locations">
                    <option value="General Luna">
                    <option value="Cloud 9">
                    <option value="Pacifico">
                    <option value="Pilar">
                    <option value="Dapa">
                    <option value="Other">
                </datalist>
            </div>
            <div class="search-segment" id="whenSegment">
                <span class="search-label">When</span>
                <input type="text" id="whenDisplay" name="when" placeholder="Add dates" autocomplete="off" readonly>
                <input type="hidden" id="checkInField" name="check_in" value="<?= htmlspecialchars($_GET['check_in'] ?? '') ?>">
                <input type="hidden" id="checkOutField" name="check_out" value="<?= htmlspecialchars($_GET['check_out'] ?? '') ?>">
                <input type="hidden" id="timeInField" name="time_in" value="<?= htmlspecialchars($_GET['time_in'] ?? '') ?>">
                <input type="hidden" id="timeOutField" name="time_out" value="<?= htmlspecialchars($_GET['time_out'] ?? '') ?>">
            </div>
            <div class="search-segment">
                <span class="search-label">Max price</span>
                <input type="number" step="0.01" name="max_price" placeholder="Any" value="<?= htmlspecialchars($maxPrice) ?>">
            </div>
            <button type="submit" class="search-submit">
                <span>Search</span>
            </button>
        </form>
    </section>

    <div class="date-panel" id="datePanel" hidden>
        <div class="date-panel-inner">
            <div class="date-panel-header">Select your dates</div>
            <div class="date-panel-body">
                <div class="date-column">
                    <label>Check-in
                        <input type="date" id="checkInPicker">
                    </label>
                    <label style="margin-top:0.4rem;">Time-in
                        <input type="time" id="timeInPicker">
                    </label>
                </div>
                <div class="date-column">
                    <label>Check-out
                        <input type="date" id="checkOutPicker">
                    </label>
                    <label style="margin-top:0.4rem;">Time-out
                        <input type="time" id="timeOutPicker">
                    </label>
                </div>
            </div>
            <div class="date-panel-footer">
                <button type="button" class="btn-small" id="dateCancelBtn">Clear</button>
                <button type="button" class="btn-primary" id="dateApplyBtn">Apply</button>
            </div>
        </div>
    </div>

    <main class="home-main">
        <section class="home-section">
            <div class="home-section-header">
                <h2>Map of accommodations</h2>
            </div>  
            <div id="homeMap" class="home-map"></div>
        </section>

        <section class="home-section">
            <div class="home-section-header">
                <h2>Popular homes in Siargao</h2>
                <div class="home-scroll-controls">
                    <button type="button" class="home-scroll-btn" data-target="homeScroller" data-dir="left">&#8249;</button>
                    <button type="button" class="home-scroll-btn" data-target="homeScroller" data-dir="right">&#8250;</button>
                </div>
            </div>
            <div class="home-property-scroller" id="homeScroller">
                <?php foreach ($properties as $p): ?>
                    <article class="property-card home-property-card">
                        <div class="home-card-badge"></div>
                        <div class="property-image" style="background-image:url('<?= htmlspecialchars($p['image_url'] ?: 'assets/placeholder.jpg') ?>')"></div>
                        <div class="property-body">
                            <h3><?= htmlspecialchars($p['name']) ?></h3>
                            <p class="property-location"><?= htmlspecialchars($p['location']) ?> · Owner: <a href="owner_profile.php?owner_id=<?= (int)$p['owner_id'] ?>"><?= htmlspecialchars($p['owner_name']) ?></a></p>
                            <p class="property-price">₱<?= number_format($p['price_per_night'], 2) ?> / night</p>
                            <p class="property-status <?= (!empty($p['active_bookings']) && $p['active_bookings'] > 0) ? 'booked' : 'available' ?>">
                                <?= (!empty($p['active_bookings']) && $p['active_bookings'] > 0) ? 'Booked' : 'Available' ?>
                            </p>
                            <?php if (!empty($p['rating_count']) && $p['avg_rating'] !== null): ?>
                                <p class="property-rating">
                                    <span class="rating-stars">
                                        <?php $fullStars = (int)round($p['avg_rating']);
                                        echo str_repeat('★', max(1, min($fullStars, 5))); ?>
                                    </span>
                                    <span class="rating-number"><?= number_format($p['avg_rating'], 2) ?></span>
                                    <span class="rating-count">(<?= (int)$p['rating_count'] ?>)</span>
                                </p>
                            <?php endif; ?>
                            <p class="property-amenities">
                                <?= nl2br(htmlspecialchars($p['amenities'])) ?>
                            </p>
                            <p class="home-card-cta"><em>Create an account or log in to book this stay.</em></p>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (empty($properties)): ?>
                    <p>No approved accommodations yet. Check back soon!</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="home-section" id="about">
            <div class="home-section-header">
                <h2>About HabitaSiargao</h2>
            </div>
            <div class="panel">
                <p>
                    HabitaSiargao helps tourists discover and book stays around Siargao Island
                    while connecting directly with trusted local owners.
                </p>
                <p>
                    Browse islands favorite homes, see real guest reviews, and use the built-in
                    map to quickly find the best route to your accommodation.
                </p>
            </div>
        </section>
    </main>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var mapEl = document.getElementById('homeMap');
        if (mapEl) {
            var map = L.map('homeMap').setView([9.8486, 126.0458], 11);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(map);

            var locationCoords = {
                'General Luna': [9.7895, 126.1651],
                'Cloud 9': [9.8021, 126.1722],
                'Pacifico': [9.9604, 126.2182],
                'Pilar': [9.8552, 126.0578],
                'Dapa': [9.7599, 126.0468],
                'Other': [9.8486, 126.0458]
            };

            var phpProperties = <?php echo json_encode($properties, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var bounds = [];

            phpProperties.forEach(function (p) {
                var coords = null;

                if (p.latitude && p.longitude) {
                    var lat = parseFloat(p.latitude);
                    var lng = parseFloat(p.longitude);
                    if (!isNaN(lat) && !isNaN(lng)) {
                        coords = [lat, lng];
                    }
                }

                if (!coords) {
                    if (!p.location || !locationCoords[p.location]) {
                        return;
                    }
                    coords = locationCoords[p.location];
                }

                var marker = L.marker(coords).addTo(map);
                var destLat = coords[0];
                var destLng = coords[1];
                var mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' +
                    encodeURIComponent(destLat + ',' + destLng);

                var popupHtml = '' +
                    '<strong>' + (p.name || '') + '</strong><br>' +
                    (p.location || '') + '<br>' +
                    '₱' + (p.price_per_night || '') + ' / night' + '<br>' +
                    '<a href="' + mapsUrl + '" target="_blank" rel="noopener" style="color:#1a73e8; font-size:0.85rem;">Open in Google Maps</a>';

                marker.bindPopup(popupHtml);
                bounds.push(coords);
            });

            if (bounds.length > 0) {
                map.fitBounds(bounds, { padding: [30, 30] });
            }
        }

        var buttons = document.querySelectorAll('.home-scroll-btn');
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-target');
                var dir = btn.getAttribute('data-dir');
                var scroller = document.getElementById(targetId);
                if (!scroller) return;
                var amount = scroller.clientWidth * 0.8;
                scroller.scrollBy({ left: dir === 'left' ? -amount : amount, behavior: 'smooth' });
            });
        });

        var whenSegment = document.getElementById('whenSegment');
        var datePanel = document.getElementById('datePanel');
        var whenDisplay = document.getElementById('whenDisplay');
        var checkInField = document.getElementById('checkInField');
        var checkOutField = document.getElementById('checkOutField');
        var checkInPicker = document.getElementById('checkInPicker');
        var checkOutPicker = document.getElementById('checkOutPicker');
        var timeInField = document.getElementById('timeInField');
        var timeOutField = document.getElementById('timeOutField');
        var timeInPicker = document.getElementById('timeInPicker');
        var timeOutPicker = document.getElementById('timeOutPicker');
        var applyBtn = document.getElementById('dateApplyBtn');
        var clearBtn = document.getElementById('dateCancelBtn');

        function updateWhenDisplay() {
            if (checkInField.value && checkOutField.value) {
                var timePart = '';
                if (timeInField.value && timeOutField.value) {
                    timePart = ' (' + timeInField.value + '–' + timeOutField.value + ')';
                }
                whenDisplay.value = checkInField.value + ' → ' + checkOutField.value + timePart;
            } else if (checkInField.value) {
                whenDisplay.value = checkInField.value;
            } else {
                whenDisplay.value = '';
            }
        }

        // Initialize from query params
        if (checkInField.value) checkInPicker.value = checkInField.value;
        if (checkOutField.value) checkOutPicker.value = checkOutField.value;
        if (timeInField.value) timeInPicker.value = timeInField.value;
        if (timeOutField.value) timeOutPicker.value = timeOutField.value;
        updateWhenDisplay();

        whenSegment.addEventListener('click', function () {
            datePanel.hidden = !datePanel.hidden;
        });

        applyBtn.addEventListener('click', function () {
            checkInField.value = checkInPicker.value;
            checkOutField.value = checkOutPicker.value;
            timeInField.value = timeInPicker.value;
            timeOutField.value = timeOutPicker.value;
            updateWhenDisplay();
            datePanel.hidden = true;
        });

        clearBtn.addEventListener('click', function () {
            checkInField.value = '';
            checkOutField.value = '';
            checkInPicker.value = '';
            checkOutPicker.value = '';
            timeInField.value = '';
            timeOutField.value = '';
            timeInPicker.value = '';
            timeOutPicker.value = '';
            updateWhenDisplay();
        });

        document.addEventListener('click', function (e) {
            if (!datePanel.hidden && !datePanel.contains(e.target) && !whenSegment.contains(e.target)) {
                datePanel.hidden = true;
            }
        });

        var hamburger = document.getElementById('homeHamburger');
        var menu = document.getElementById('homeMenu');
        if (hamburger && menu) {
            hamburger.addEventListener('click', function (e) {
                e.stopPropagation();
                menu.hidden = !menu.hidden;
            });

            document.addEventListener('click', function (e) {
                if (!menu.hidden && !menu.contains(e.target) && !hamburger.contains(e.target)) {
                    menu.hidden = true;
                }
            });
        }
    });
    </script>
</body>
</html>