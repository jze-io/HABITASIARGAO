<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

// Debug: Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die('Error: User not logged in');
}

// Debug: Check if user is an owner
if ($_SESSION['role'] !== 'owner') {
    die('Error: Only owners can add properties');
}

$ownerId = $_SESSION['user_id'];
$errors = [];
$success = false;

// Ensure owner is verified before allowing property creation
$verifyStmt = $pdo->prepare('SELECT is_verified FROM owner_profiles WHERE user_id = ?');
$verifyStmt->execute([$ownerId]);
$verifyRow = $verifyStmt->fetch();
$isVerifiedOwner = $verifyRow && (int)$verifyRow['is_verified'] === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isVerifiedOwner) {
        if (!headers_sent()) {
            header('Location: dashboards/owner_dashboard.php?verify_required=1');
        }
        exit;
    }
    $name            = trim($_POST['name'] ?? '');
    $location        = $_POST['location'] ?? '';
    $pricePerNight   = $_POST['price_per_night'] ?? '';
    
    // Handle amenities - could be array from checkboxes or string
    $amenities = $_POST['amenities'] ?? [];
    if (is_array($amenities)) {
        $amenities = implode(', ', array_filter($amenities, 'trim'));
    } else {
        $amenities = trim($amenities);
    }
    
    $description     = trim($_POST['description'] ?? '');
    $latitude        = trim($_POST['latitude'] ?? '');
    $longitude       = trim($_POST['longitude'] ?? '');
    $imagePaths      = [];

    if ($name === '' || $location === '' || $pricePerNight === '') {
        $errors[] = 'Name, location, and price per night are required.';
    }

    if (!is_numeric($pricePerNight) || $pricePerNight <= 0) {
        $errors[] = 'Price per night must be a positive number.';
    }

    if ($latitude !== '' && !is_numeric($latitude)) {
        $errors[] = 'Latitude must be a valid number.';
    }

    if ($longitude !== '' && !is_numeric($longitude)) {
        $errors[] = 'Longitude must be a valid number.';
    }

    // Handle multiple image uploads
    if (!empty($_FILES['property_images']['name'][0])) {
        $uploadDir = __DIR__ . '/uploads/properties/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        $maxFiles = 5;
        $fileCount = count($_FILES['property_images']['name']);
        
        if ($fileCount > $maxFiles) {
            $errors[] = "You can upload a maximum of $maxFiles images.";
        } else {
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['property_images']['error'][$i] === UPLOAD_ERR_OK) {
                    $fileTmp = $_FILES['property_images']['tmp_name'][$i];
                    $fileName = basename($_FILES['property_images']['name'][$i]);
                    $fileSize = $_FILES['property_images']['size'][$i];
                    $fileType = mime_content_type($fileTmp);

                    if (!in_array($fileType, $allowedTypes, true)) {
                        $errors[] = "$fileName: Invalid image type. Only JPG, PNG, or WEBP allowed.";
                        continue;
                    }
                    
                    if ($fileSize > 4 * 1024 * 1024) {
                        $errors[] = "$fileName: Image is too large. Max 4MB per file.";
                        continue;
                    }

                    $ext = pathinfo($fileName, PATHINFO_EXTENSION);
                    $newName = 'prop_' . $ownerId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '_' . $i . '.' . $ext;
                    $targetPath = $uploadDir . $newName;

                    if (move_uploaded_file($fileTmp, $targetPath)) {
                        $imagePaths[] = 'uploads/properties/' . $newName;
                    } else {
                        $errors[] = "Failed to upload $fileName. Please try again.";
                    }
                } elseif ($_FILES['property_images']['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                    $errors[] = "Error uploading file: " . $_FILES['property_images']['name'][$i];
                }
            }
        }
    } else {
        $errors[] = 'Please upload at least one image of the property.';
    }

    if (empty($errors) && !empty($imagePaths)) {
        try {
            $pdo->beginTransaction();

            // Insert property without image_url (since we're using a separate table now)
            $stmt = $pdo->prepare("
                INSERT INTO properties (owner_id, name, description, location, price_per_night, amenities, latitude, longitude, status)
                VALUES (:owner_id, :name, :description, :location, :price, :amenities, :latitude, :longitude, 'pending')
            ");

            $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
            $stmt->bindValue(':name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':description', $description, PDO::PARAM_STR);
            $stmt->bindValue(':location', $location, PDO::PARAM_STR);
            $stmt->bindValue(':price', $pricePerNight);
            $stmt->bindValue(':amenities', $amenities, PDO::PARAM_STR);
            $stmt->bindValue(':latitude', $latitude !== '' ? $latitude : null);
            $stmt->bindValue(':longitude', $longitude !== '' ? $longitude : null);

            $stmt->execute();
            $propertyId = $pdo->lastInsertId();

            // Insert property images
            $imageStmt = $pdo->prepare("
                INSERT INTO property_images (property_id, image_path, is_primary)
                VALUES (:property_id, :image_path, :is_primary)
            ");

            foreach ($imagePaths as $index => $imagePath) {
                $imageStmt->execute([
                    ':property_id' => $propertyId,
                    ':image_path' => $imagePath,
                    ':is_primary' => $index === 0 ? 1 : 0  // First image is primary
                ]);
            }

            $pdo->commit();
            $success = true;
            header('Location: dashboards/owner_dashboard.php?added=1');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'An error occurred while saving the property. Please try again.';
            error_log('Property save error: ' . $e->getMessage());
        }
    }
}

if (!headers_sent() && ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
    header('Location: dashboards/owner_dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Property - HabitaSiargao</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .error { color: red; margin-bottom: 15px; }
        .success { color: green; margin-bottom: 15px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; }
        input[type="text"], 
        input[type="number"],
        textarea { 
            width: 100%; 
            padding: 8px; 
            margin-bottom: 10px; 
            border: 1px solid #ddd; 
            border-radius: 4px; 
        }
        button { 
            background: #4CAF50; 
            color: white; 
            padding: 10px 15px; 
            border: none; 
            border-radius: 4px; 
            cursor: pointer; 
        }
        button:hover { background: #45a049; }
    </style>
</head>
<body>
    <h1>Add New Property</h1>
    
    <?php if (!empty($errors)): ?>
        <div class="error">
            <h3>Errors:</h3>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success">
            Property added successfully!
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <div class="form-group">
            <label for="name">Property Name *</label>
            <input type="text" id="name" name="name" required>
        </div>
        
        <div class="form-group">
            <label for="location">Location *</label>
            <input type="text" id="location" name="location" required>
        </div>
        
        <div class="form-group">
            <label for="price_per_night">Price per Night (PHP) *</label>
            <input type="number" id="price_per_night" name="price_per_night" min="0" step="0.01" required>
        </div>
        
        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4"></textarea>
        </div>
        
        <div class="form-group">
            <label for="amenities">Amenities (comma separated)</label>
            <input type="text" id="amenities" name="amenities">
        </div>
        
        <div class="form-group">
            <label for="latitude">Latitude (optional)</label>
            <input type="text" id="latitude" name="latitude">
        </div>
        
        <div class="form-group">
            <label for="longitude">Longitude (optional)</label>
            <input type="text" id="longitude" name="longitude">
        </div>
        
        <div class="form-group">
            <label for="property_images">Property Images (max 5) *</label>
            <input type="file" id="property_images" name="property_images[]" multiple accept="image/*" required>
        </div>
        
        <button type="submit">Add Property</button>
    </form>
    
    <div style="margin-top: 20px;">
        <a href="dashboards/owner_dashboard.php">← Back to Dashboard</a>
    </div>
</body>
</html>