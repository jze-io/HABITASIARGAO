<?php
session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'owner') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$ownerId = $_SESSION['user_id'];
$errors = [];
$success = false;

// Ensure upload directory exists
$uploadDir = __DIR__ . '/uploads/owners';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Fetch existing profile if any
$profileStmt = $pdo->prepare('SELECT * FROM owner_profiles WHERE user_id = ?');
$profileStmt->execute([$ownerId]);
$profile = $profileStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName   = trim($_POST['full_name'] ?? '');
    $displayName = trim($_POST['display_name'] ?? '');
    $mobile     = trim($_POST['mobile_number'] ?? '');
    $mobileNotes = trim($_POST['mobile_notes'] ?? '');
    $languages  = trim($_POST['languages_spoken'] ?? '');
    $bio        = trim($_POST['short_bio'] ?? '');

    $businessName   = trim($_POST['business_name'] ?? '');
    $businessAddr   = trim($_POST['business_address'] ?? '');
    $tin            = trim($_POST['tin'] ?? '');
    $dotNo          = trim($_POST['dot_accreditation_no'] ?? '');
    $permitNo       = trim($_POST['business_permit_no'] ?? '');

    $payoutMethod   = $_POST['payout_method'] ?? null;
    $bankName       = trim($_POST['bank_name'] ?? '');
    $bankAccName    = trim($_POST['bank_account_name'] ?? '');
    $bankAccNo      = trim($_POST['bank_account_number'] ?? '');
    $ewalletNo      = trim($_POST['ewallet_number'] ?? '');

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }

    // Simple payout validation: if bank selected, require bank fields; if gcash/maya, require ewallet number
    if ($payoutMethod === 'bank') {
        if ($bankName === '' || $bankAccName === '' || $bankAccNo === '') {
            $errors[] = 'Bank details are required when payout method is Bank Transfer.';
        }
    } elseif ($payoutMethod === 'gcash' || $payoutMethod === 'maya') {
        if ($ewalletNo === '') {
            $errors[] = 'GCash/Maya number is required for e-wallet payout.';
        }
    }

    // Handle file uploads (optional)
    $profilePicPath = $profile['profile_picture'] ?? null;
    $mayorPath      = $profile['mayors_permit_path'] ?? null;
    $dotCertPath    = $profile['dot_certificate_path'] ?? null;
    $govIdPath      = $profile['government_id_path'] ?? null;

    $allowedExt = ['jpg','jpeg','png','pdf'];

    $fileFields = [
        'profile_picture'   => &$profilePicPath,
        'mayors_permit'     => &$mayorPath,
        'dot_certificate'   => &$dotCertPath,
        'government_id'     => &$govIdPath,
    ];

    foreach ($fileFields as $field => &$pathVar) {
        if (!empty($_FILES[$field]['name']) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
            $tmp  = $_FILES[$field]['tmp_name'];
            $name = basename($_FILES[$field]['name']);
            $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                $errors[] = 'Invalid file type for ' . $field . '. Allowed: jpg, png, pdf.';
                continue;
            }
            $safeName = $field . '_' . $ownerId . '_' . time() . '.' . $ext;
            $destPath = $uploadDir . '/' . $safeName;
            if (move_uploaded_file($tmp, $destPath)) {
                $pathVar = 'uploads/owners/' . $safeName;
            } else {
                $errors[] = 'Failed to upload file for ' . $field . '.';
            }
        }
    }
    unset($pathVar);

    if (empty($errors)) {
        if ($profile) {
            $stmt = $pdo->prepare('UPDATE owner_profiles
                SET full_name = :full_name,
                    display_name = :display_name,
                    profile_picture = :profile_picture,
                    mobile_number = :mobile_number,
                    mobile_notes = :mobile_notes,
                    languages_spoken = :languages_spoken,
                    short_bio = :short_bio,
                    business_name = :business_name,
                    business_address = :business_address,
                    tin = :tin,
                    dot_accreditation_no = :dot_no,
                    business_permit_no = :permit_no,
                    mayors_permit_path = :mayor_path,
                    dot_certificate_path = :dot_path,
                    government_id_path = :gov_id_path,
                    payout_method = :payout_method,
                    bank_name = :bank_name,
                    bank_account_name = :bank_acc_name,
                    bank_account_number = :bank_acc_no,
                    ewallet_number = :ewallet_no
                WHERE user_id = :uid');
        } else {
            $stmt = $pdo->prepare('INSERT INTO owner_profiles (
                    user_id, full_name, display_name, profile_picture,
                    mobile_number, mobile_notes, languages_spoken, short_bio,
                    business_name, business_address, tin, dot_accreditation_no,
                    business_permit_no, mayors_permit_path, dot_certificate_path,
                    government_id_path, payout_method, bank_name,
                    bank_account_name, bank_account_number, ewallet_number
                ) VALUES (
                    :uid, :full_name, :display_name, :profile_picture,
                    :mobile_number, :mobile_notes, :languages_spoken, :short_bio,
                    :business_name, :business_address, :tin, :dot_no,
                    :permit_no, :mayor_path, :dot_path,
                    :gov_id_path, :payout_method, :bank_name,
                    :bank_acc_name, :bank_acc_no, :ewallet_no
                )');
        }

        $stmt->execute([
            ':uid'            => $ownerId,
            ':full_name'      => $fullName,
            ':display_name'   => $displayName ?: null,
            ':profile_picture'=> $profilePicPath,
            ':mobile_number'  => $mobile ?: null,
            ':mobile_notes'   => $mobileNotes ?: null,
            ':languages_spoken'=> $languages ?: null,
            ':short_bio'      => $bio ?: null,
            ':business_name'  => $businessName ?: null,
            ':business_address'=> $businessAddr ?: null,
            ':tin'            => $tin ?: null,
            ':dot_no'         => $dotNo ?: null,
            ':permit_no'      => $permitNo ?: null,
            ':mayor_path'     => $mayorPath,
            ':dot_path'       => $dotCertPath,
            ':gov_id_path'    => $govIdPath,
            ':payout_method'  => $payoutMethod ?: null,
            ':bank_name'      => $bankName ?: null,
            ':bank_acc_name'  => $bankAccName ?: null,
            ':bank_acc_no'    => $bankAccNo ?: null,
            ':ewallet_no'     => $ewalletNo ?: null,
        ]);

        $success = true;
        $profile = $profileStmt = null;
        $profileStmt = $pdo->prepare('SELECT * FROM owner_profiles WHERE user_id = ?');
        $profileStmt->execute([$ownerId]);
        $profile = $profileStmt->fetch();
    }
}

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile | HabitaSiargao</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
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
            text-decoration: none;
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
            letter-spacing: 0.5px;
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
            gap: 1rem;
        }
        
        .user-nav a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .user-nav a:hover {
            background: rgba(255, 255, 255, 0.15);
        }
        
        .user-name {
            color: white;
            font-weight: 500;
            padding: 0.5rem 1rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 4px;
            font-size: 0.9rem;
        }
        
        .dashboard-content {
            max-width: 1000px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }
        
        .panel {
            background: white;
            border-radius: 10px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 2rem;
        }
        
        .panel h2 {
            color: var(--teal-dark);
            margin: 0 0 1.5rem 0;
            padding-bottom: 1rem;
            border-bottom: 2px solid #f0f0f0;
            font-size: 1.5rem;
        }
        
        .panel h3 {
            color: var(--teal);
            margin: 1.5rem 0 1rem;
            font-size: 1.2rem;
            grid-column: 1 / -1;
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        .span-2 {
            grid-column: 1 / -1;
        }
        
        label {
            display: block;
            margin-bottom: 1.5rem;
            color: #555;
            font-size: 0.95rem;
        }
        
        label > *:first-child {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #333;
        }
        
        input[type="text"],
        input[type="tel"],
        input[type="email"],
        input[type="number"],
        input[type="file"],
        select,
        textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        
        input[type="text"]:focus,
        input[type="tel"]:focus,
        input[type="email"]:focus,
        input[type="number"]:focus,
        select:focus,
        textarea:focus {
            border-color: var(--teal);
            box-shadow: 0 0 0 3px rgba(30, 178, 166, 0.2);
            outline: none;
        }
        
        textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .btn-primary {
            background: var(--teal);
            color: white;
            border: none;
            padding: 0.8rem 1.5rem;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            text-align: center;
            display: inline-block;
            margin-top: 1rem;
        }
        
        .btn-primary:hover {
            background: var(--teal-dark);
            transform: translateY(-2px);
        }
        
        .alert {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 6px;
        }
        
        .alert-error {
            background-color: #ffebee;
            border-left: 4px solid #f44336;
            color: #c62828;
        }
        
        .alert-success {
            background-color: #e8f5e9;
            border-left: 4px solid #4caf50;
            color: #2e7d32;
        }
        
        .profile-photo-container {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .profile-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #f0f0f0;
        }
        
        .file-upload {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        
        .file-upload-btn {
            background: #f5f5f5;
            color: #555;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid #ddd;
            font-size: 0.9rem;
        }
        
        .file-upload-btn:hover {
            background: #eee;
        }
        
        .file-upload input[type="file"] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        @media (max-width: 768px) {
            .grid-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="dashboard owner-dashboard">
<header class="dashboard-header">
    <div class="logo-container">
        <img src="logo.png" alt="HabitaSiargao Logo" class="logo">
        <h1>HABITA<span class="teal-text">SIARGAO</span></h1>
    </div>
    <nav class="user-nav">
        <a href="dashboards/owner_dashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        <span class="user-name"><?= htmlspecialchars($_SESSION['name']) ?></span>
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </nav>
</header>
<main class="dashboard-content">
    <section class="panel">
        <h2>Owner Verification & Profile</h2>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $e) echo '<p>'.htmlspecialchars($e).'</p>'; ?>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success">
                <p>Profile saved successfully.</p>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="grid-2">
            <h3 class="span-2">1. Personal Identity</h3>
            <label>Full Name (as per ID)
                <input type="text" name="full_name" required value="<?php echo htmlspecialchars($profile['full_name'] ?? ''); ?>">
            </label>
            <label>Display Name (e.g., Ace)
                <input type="text" name="display_name" value="<?php echo htmlspecialchars($profile['display_name'] ?? ''); ?>">
            </label>
            <label>Profile Picture
                <input type="file" name="profile_picture">
                <?php if (!empty($profile['profile_picture'])): ?>
                    <small>Current: <a href="<?php echo htmlspecialchars($profile['profile_picture']); ?>" target="_blank">View</a></small>
                <?php endif; ?>
            </label>
            <label>Mobile Number
                <input type="text" name="mobile_number" value="<?php echo htmlspecialchars($profile['mobile_number'] ?? ''); ?>">
            </label>
            <label>Mobile Notes (WhatsApp/Viber, signal info)
                <input type="text" name="mobile_notes" value="<?php echo htmlspecialchars($profile['mobile_notes'] ?? ''); ?>">
            </label>
            <label>Languages Spoken
                <input type="text" name="languages_spoken"  value="<?php echo htmlspecialchars($profile['languages_spoken'] ?? ''); ?>">
            </label>
            <label class="span-2">Short Bio
                <textarea name="short_bio" rows="3"><?php echo htmlspecialchars($profile['short_bio'] ?? ''); ?></textarea>
            </label>

            <h3 class="span-2">2. Legal & Business Verification</h3>
            <label>Business / Trade Name
                <input type="text" name="business_name" value="<?php echo htmlspecialchars($profile['business_name'] ?? ''); ?>">
            </label>
            <label>Business Address
                <input type="text" name="business_address" placeholder="Brgy., Municipality" value="<?php echo htmlspecialchars($profile['business_address'] ?? ''); ?>">
            </label>
            <label>TIN
                <input type="text" name="tin" value="<?php echo htmlspecialchars($profile['tin'] ?? ''); ?>">
            </label>
            <label>DOT Accreditation No.
                <input type="text" name="dot_accreditation_no" value="<?php echo htmlspecialchars($profile['dot_accreditation_no'] ?? ''); ?>">
            </label>
            <label>Business Permit No.
                <input type="text" name="business_permit_no" value="<?php echo htmlspecialchars($profile['business_permit_no'] ?? ''); ?>">
            </label>

            <label>Mayor's Permit (scan)
                <input type="file" name="mayors_permit">
                <?php if (!empty($profile['mayors_permit_path'])): ?>
                    <small>Current: <a href="<?php echo htmlspecialchars($profile['mayors_permit_path']); ?>" target="_blank">View</a></small>
                <?php endif; ?>
            </label>
            <label>DOT Certificate (scan)
                <input type="file" name="dot_certificate">
                <?php if (!empty($profile['dot_certificate_path'])): ?>
                    <small>Current: <a href="<?php echo htmlspecialchars($profile['dot_certificate_path']); ?>" target="_blank">View</a></small>
                <?php endif; ?>
            </label>
            <label>Valid Government ID (scan)
                <input type="file" name="government_id">
                <?php if (!empty($profile['government_id_path'])): ?>
                    <small>Current: <a href="<?php echo htmlspecialchars($profile['government_id_path']); ?>" target="_blank">View</a></small>
                <?php endif; ?>
            </label>

            <h3 class="span-2">3. Payout Details</h3>
            <label>Payout Method Preference
                <select name="payout_method">
                    <option value="">-- Select --</option>
                    <option value="bank" <?php echo (isset($profile['payout_method']) && $profile['payout_method']==='bank') ? 'selected' : ''; ?>>Bank Transfer</option>
                    <option value="gcash" <?php echo (isset($profile['payout_method']) && $profile['payout_method']==='gcash') ? 'selected' : ''; ?>>GCash</option>
                    <option value="maya" <?php echo (isset($profile['payout_method']) && $profile['payout_method']==='maya') ? 'selected' : ''; ?>>Maya</option>
                </select>
            </label>
            <label>Bank Name
                <input type="text" name="bank_name" value="<?php echo htmlspecialchars($profile['bank_name'] ?? ''); ?>">
            </label>
            <label>Bank Account Name
                <input type="text" name="bank_account_name" value="<?php echo htmlspecialchars($profile['bank_account_name'] ?? ''); ?>">
            </label>
            <label>Bank Account Number
                <input type="text" name="bank_account_number" value="<?php echo htmlspecialchars($profile['bank_account_number'] ?? ''); ?>">
            </label>
            <label>GCash / Maya Number
                <input type="text" name="ewallet_number" value="<?php echo htmlspecialchars($profile['ewallet_number'] ?? ''); ?>">
            </label>

            <button type="submit" class="btn-primary span-2">Save Profile</button>
        </form>
    </section>
</main>
</body>
</html>