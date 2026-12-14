
<?php
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'patient') {
    header("Location: index.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$error_message = '';
$success = '';

$stmt = $conn->prepare(
    "SELECT age, gender, address, emergency_contact, insurance_details
     FROM patients WHERE user_id = ?"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$age = $profile['age'] ?? '';
$gender = $profile['gender'] ?? '';
$address = $profile['address'] ?? '';
$emergency = $profile['emergency_contact'] ?? '';
$insurance = $profile['insurance_details'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $age = trim($_POST['age'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $emergency = trim($_POST['emergency_contact'] ?? '');
    $insurance = trim($_POST['insurance_details'] ?? '');

    if ($age === '' || $gender === '' || $address === '' || $emergency === '') {
        $error_message = "Please fill in all required fields.";
    } elseif (!ctype_digit($age) || (int)$age < 1 || (int)$age > 100) {
        $error_message = "Please enter a valid age.";
    } elseif (!in_array($gender, ['Male', 'Female', 'Other', 'Prefer not to say'], true)) {
        $error_message = "Please select a valid gender.";
    } elseif (!preg_match('/^[0-9]{10}$/', $emergency)) {
        $error_message = "Please enter a valid emergency contact number.";
    } else {
        $age = (int)$age;

        $stmt = $conn->prepare(
            "INSERT INTO patients
             (user_id, age, gender, address, emergency_contact, insurance_details)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
             age = VALUES(age),
             gender = VALUES(gender),
             address = VALUES(address),
             emergency_contact = VALUES(emergency_contact),
             insurance_details = VALUES(insurance_details)"
        );

        $stmt->bind_param(
            "iissss",
            $user_id,
            $age,
            $gender,
            $address,
            $emergency,
            $insurance
        );

        if ($stmt->execute()) {
            $stmt->close();
            header("Location: patient-dashboard.php");
            exit();
        } else {
            $error_message = "Unable to save profile. Please try again.";
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Complete Profile - Ruby Hall Clinic</title>
<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}
body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: linear-gradient(135deg, #e0f2fe, #f8fafc);
}
.card {
    background: white;
    width: 100%;
    max-width: 520px;
    padding: 30px;
    border-radius: 16px;
    box-shadow: 0 12px 35px rgba(0,0,0,.12);
}
h2 {
    color: #0f172a;
    text-align: center;
    margin-bottom: 8px;
}
.subtitle {
    text-align: center;
    color: #64748b;
    margin-bottom: 22px;
    font-size: 14px;
}
.form-group {
    margin-bottom: 15px;
}
label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 6px;
}
input, select, textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
}
textarea {
    resize: vertical;
    min-height: 75px;
}
input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #0284c7;
}
.btn {
    width: 100%;
    border: none;
    background: #0284c7;
    color: white;
    padding: 12px;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 700;
    cursor: pointer;
}
.btn:hover {
    background: #0369a1;
}
.error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #f87171;
    padding: 10px;
    border-radius: 8px;
    margin-bottom: 15px;
}
</style>
</head>
<body>
<div class="card">
    <h2>Complete Your Profile</h2>
    <p class="subtitle">Please provide your details to continue.</p>

    <?php if ($error_message !== ''): ?>
        <div class="error">
            <?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="complete-profile.php">
        <div class="form-group">
            <label for="age">Age *</label>
            <input type="number" id="profile_age" name="age"
            class="form-control"
            min="1" max="100" step="1"
            oninput="if(this.value.length > 3) this.value = this.value.slice(0,3);"
            required
            value="<?php echo htmlspecialchars((string)$profile['age'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>

        <div class="form-group">
            <label for="gender">Gender *</label>
            <select id="gender" name="gender" required>
                <option value="">Select gender</option>
                <?php foreach (['Male', 'Female', 'Other', 'Prefer not to say'] as $g): ?>
                    <option value="<?= htmlspecialchars($g) ?>"
                        <?= $gender === $g ? 'selected' : '' ?>>
                        <?= htmlspecialchars($g) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="address">Address *</label>
            <textarea id="address" name="address" required><?= htmlspecialchars($address, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="form-group">
            <label for="emergency_contact">Emergency Contact *</label>
            <input type="tel" id="emergency_contact"
                   name="emergency_contact" required maxlength="10" minlength="10"
                   pattern="[0-9]{10}" inputmode="numeric"
                   value="<?= htmlspecialchars($emergency, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Enter contact number">
        </div>

        <div class="form-group">
            <label for="insurance_details">Insurance Details (Optional)</label>
            <textarea id="insurance_details" name="insurance_details"><?= htmlspecialchars($insurance, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <button type="submit" class="btn">Save Profile</button>
    </form>
</div>
</body>
</html>