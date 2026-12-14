<?php
date_default_timezone_set('Asia/Kolkata');
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once 'config/db.php';

// Flash messages after redirects
$success_msg = $_SESSION['success_msg'] ?? '';
$error_msg = $_SESSION['error_msg'] ?? '';
$active_tab = $_SESSION['active_tab'] ?? 'statusTab';

unset($_SESSION['success_msg'], $_SESSION['error_msg'], $_SESSION['active_tab']);

if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role'] ?? '') !== 'patient') {
    header("Location: index.php");
    exit();
}

$patient_id = (int)$_SESSION['user_id'];
$patient_name = $_SESSION['username'] ?? 'Patient';

// Allowed appointment dates and hourly slots
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

$allowed_times = [];
for ($hour = 9; $hour <= 14; $hour++) {
    $allowed_times[] = sprintf('%02d:00:00', $hour);
}
for ($hour = 15; $hour <= 21; $hour++) {
    $allowed_times[] = sprintf('%02d:00:00', $hour);
}

// Fetch patient profile
$profile = [
    'age' => '',
    'gender' => '',
    'address' => '',
    'emergency_contact' => '',
    'insurance_details' => ''
];

$profile_stmt = $conn->prepare("
    SELECT age, gender, address, emergency_contact, insurance_details
    FROM patients
    WHERE user_id = ?
");

if ($profile_stmt) {
    $profile_stmt->bind_param("i", $patient_id);
    $profile_stmt->execute();
    $result = $profile_stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $profile = array_merge($profile, $row);
    }
    $profile_stmt->close();
}

$show_profile_form = empty($profile['age']);

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $age = trim($_POST['age'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $emergency = trim($_POST['emergency_contact'] ?? '');
    $insurance = trim($_POST['insurance_details'] ?? '');

    $active_tab = 'profileTab';
    $show_profile_form = true;

    // Keep entered values if validation fails
    $profile = [
        'age' => $age,
        'gender' => $gender,
        'address' => $address,
        'emergency_contact' => $emergency,
        'insurance_details' => $insurance
    ];

    if ($age === '' || $gender === '' || $address === '' || $emergency === '') {
        $error_msg = "Please fill in all required profile fields.";
    } elseif (!ctype_digit($age) || (int)$age < 1 || (int)$age > 100) {
        $error_msg = "Please enter a valid age between 1 and 100.";
    } elseif (!in_array($gender, ['Male', 'Female', 'Other', 'Prefer not to say'], true)) {
        $error_msg = "Please select a valid gender.";
    } elseif (!preg_match('/^[0-9]{10}$/', $emergency)) {
        $error_msg = "Please enter a valid 10-digit emergency contact number.";
    } else {
        $age = (int)$age;

        $profile_stmt = $conn->prepare("
            INSERT INTO patients
                (user_id, age, gender, address, emergency_contact, insurance_details)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                age = VALUES(age),
                gender = VALUES(gender),
                address = VALUES(address),
                emergency_contact = VALUES(emergency_contact),
                insurance_details = VALUES(insurance_details)
        ");

        if ($profile_stmt) {
            $profile_stmt->bind_param(
                "iissss",
                $patient_id,
                $age,
                $gender,
                $address,
                $emergency,
                $insurance
            );

            if ($profile_stmt->execute()) {
                $_SESSION['success_msg'] = "Profile updated successfully!";
                $_SESSION['active_tab'] = 'profileTab';
                $profile_stmt->close();

                header("Location: patient-dashboard.php");
                exit();
            } else {
                $error_msg = "Profile update failed. Please try again.";
            }

            $profile_stmt->close();
        } else {
            $error_msg = "Database query error. Please try again.";
        }
    }
}

// Fetch doctors for booking dropdown
$doctors = [];

$doc_result = $conn->query("
    SELECT id, username, specialization
    FROM users
    WHERE LOWER(role) = 'doctor'
    ORDER BY username ASC
");

if ($doc_result) {
    while ($doc = $doc_result->fetch_assoc()) {
        $doctors[] = $doc;
    }
}

// Handle appointment booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $appointment_date = trim($_POST['appointment_date'] ?? '');
    $appointment_time = trim($_POST['appointment_time'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    $booking_error = '';

    if ($doctor_id <= 0 || $appointment_date === '' || $appointment_time === '' || $reason === '') {
        $booking_error = "Please fill in all required fields.";
    } elseif (!in_array($appointment_date, [$today, $tomorrow], true)) {
        $booking_error = "Appointments can only be booked for today or tomorrow.";
    } elseif (!in_array($appointment_time, $allowed_times, true)) {
        $booking_error = "Please select an available hourly appointment time.";
    } elseif ($appointment_date === $today && $appointment_time <= date('H:i:s')) {
        $booking_error = "You cannot book a time that has already passed.";
    } else {
        // Confirm the selected account is a doctor
        $doctor_check = $conn->prepare("
            SELECT id FROM users
            WHERE id = ? AND LOWER(role) = 'doctor'
        ");
        $doctor_check->bind_param("i", $doctor_id);
        $doctor_check->execute();
        $doctor_exists = $doctor_check->get_result()->num_rows > 0;
        $doctor_check->close();

        if (!$doctor_exists) {
            $booking_error = "Please select a valid doctor.";
        } else {
            // Prevent duplicate active appointments for the same doctor and slot
            $check = $conn->prepare("
                SELECT id FROM appointments
                WHERE doctor_id = ?
                AND appointment_date = ?
                AND appointment_time = ?
                AND LOWER(status) IN ('pending', 'confirmed')
            ");

            $check->bind_param("iss", $doctor_id, $appointment_date, $appointment_time);
            $check->execute();
            $existing = $check->get_result()->num_rows;
            $check->close();

            if ($existing > 0) {
                $booking_error = "This time slot is already booked. Please select another time.";
            } else {
                $status = 'Pending';

                $stmt = $conn->prepare("
                    INSERT INTO appointments
                    (patient_id, doctor_id, appointment_date, appointment_time, reason, status)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                if ($stmt) {
                    $stmt->bind_param(
                        "iissss",
                        $patient_id,
                        $doctor_id,
                        $appointment_date,
                        $appointment_time,
                        $reason,
                        $status
                    );

                    if ($stmt->execute()) {
                        $_SESSION['success_msg'] = "Appointment booked successfully!";
                        $_SESSION['active_tab'] = 'statusTab';
                    } else {
                        $booking_error = "Booking failed. Please try again.";
                    }

                    $stmt->close();
                } else {
                    $booking_error = "Database query error. Please try again.";
                }
            }
        }
    }

    if ($booking_error !== '') {
        $_SESSION['error_msg'] = $booking_error;
        $_SESSION['active_tab'] = 'bookTab';
    }

    // Post/Redirect/Get: refreshing will not submit the booking again
    header("Location: patient-dashboard.php");
    exit();
}

// Fetch patient's appointments: pending first, then date/time order
$my_appointments = [];

$app_stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        a.diagnosis,
        COALESCE(u.username, 'Doctor') AS doctor_name
    FROM appointments a
    LEFT JOIN users u ON a.doctor_id = u.id
    WHERE a.patient_id = ?
    ORDER BY
        CASE WHEN LOWER(a.status) = 'pending' THEN 0 ELSE 1 END,
        a.appointment_date ASC,
        a.appointment_time ASC
");

if ($app_stmt) {
    $app_stmt->bind_param("i", $patient_id);
    $app_stmt->execute();
    $result = $app_stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $my_appointments[] = $row;
    }
    $app_stmt->close();
}

// Fetch patient medical history
$medical_records = [];

$rec_stmt = $conn->prepare("
    SELECT
        pr.id,
        pr.record_date,
        pr.diagnosis,
        pr.treatment,
        COALESCE(u.username, 'Doctor') AS doctor_name
    FROM patient_records pr
    LEFT JOIN users u ON pr.doctor_id = u.id
    WHERE pr.patient_id = ?
    ORDER BY pr.record_date DESC
");

if ($rec_stmt) {
    $rec_stmt->bind_param("i", $patient_id);
    $rec_stmt->execute();
    $result = $rec_stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $medical_records[] = $row;
    }
    $rec_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Patient Dashboard - Ruby Hall Clinic</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}

body {
    background: #f8fafc;
    color: #0f172a;
}

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    background: #fff;
    padding: 12px 32px;
    border-bottom: 1px solid #e2e8f0;
    box-shadow: 0 2px 4px rgba(0,0,0,0.04);
}

.brand-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-logo {
    height: 44px;
    width: auto;
}

.brand-subtitle {
    font-size: 0.68rem;
    color: #64748b;
    font-weight: 700;
    letter-spacing: 0.8px;
    display: block;
    margin-bottom: 2px;
}

.brand-title {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f172a;
}

.brand-right {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.nav-btn {
    padding: 8px 14px;
    border-radius: 6px;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
    border: 1px solid #0284c7;
    background: transparent;
    color: #0284c7;
    text-decoration: none;
}

.nav-btn:hover {
    background: #f0f9ff;
}

.nav-btn.active {
    background: #0284c7;
    color: #fff;
}

.btn-logout {
    background: #ef4444;
    color: #fff;
    border-color: #ef4444;
}

.btn-logout:hover {
    background: #dc2626;
}

.container {
    max-width: 1100px;
    margin: 2rem auto;
    padding: 0 1rem;
}

.welcome-card, .card {
    background: #fff;
    border-radius: 12px;
    padding: 2rem;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
    margin-bottom: 1.5rem;
}

.welcome-card {
    text-align: center;
}

.tab-panel {
    display: none;
}

.tab-panel.active {
    display: block;
}

.form-group {
    margin-bottom: 1.25rem;
}

.form-group label {
    display: block;
    font-size: 0.88rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 6px;
}

.form-control {
    padding: 9px 12px;
    border-radius: 6px;
    border: 1px solid #cbd5e1;
    font-size: 0.9rem;
    outline: none;
    width: 100%;
}

.form-control:focus {
    border-color: #0284c7;
}

.btn-save {
    background: #0284c7;
    color: #fff;
    border: none;
    padding: 10px 20px;
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.88rem;
    cursor: pointer;
}

.btn-save:hover {
    background: #0369a1;
}

.alert-success, .alert-error {
    padding: 12px 16px;
    border-radius: 8px;
    margin-bottom: 1.25rem;
    text-align: center;
}

.alert-success {
    background: #dcfce7;
    border: 1px solid #86efac;
    color: #166534;
}

.alert-error {
    background: #fee2e2;
    border: 1px solid #f87171;
    color: #991b1b;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 1rem;
}

th, td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
    font-size: 0.9rem;
}

th {
    background: #f1f5f9;
    color: #475569;
}

.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.8rem;
    font-weight: 600;
}

.status-confirmed {
    background: #dcfce7;
    color: #166534;
}

.status-pending {
    background: #fef3c7;
    color: #92400e;
}

.status-cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.profile-value {
    color: #475569;
    margin-top: 5px;
    white-space: pre-wrap;
}

@media (max-width: 800px) {
    .dashboard-header {
        padding: 12px 16px;
    }

    .brand-right {
        width: 100%;
    }

    .nav-btn {
        padding: 8px 10px;
    }

    .card, .welcome-card {
        padding: 1.25rem;
    }
}
</style>
</head>

<body>

<header class="dashboard-header">
    <div class="brand-left">
        <img src="images/ruby-hall-logo.png"
             alt="Ruby Hall Logo"
             class="brand-logo"
             onerror="this.style.display='none'">

        <div>
            <span class="brand-subtitle">GRANT MEDICAL FOUNDATION</span>
            <h1 class="brand-title">Ruby Hall Clinic</h1>
        </div>
    </div>

    <div class="brand-right">
        <button class="nav-btn <?php echo $active_tab === 'statusTab' ? 'active' : ''; ?>"
                onclick="switchTab('statusTab', this)">
            Appointment Status
        </button>

        <button class="nav-btn <?php echo $active_tab === 'bookTab' ? 'active' : ''; ?>"
                onclick="switchTab('bookTab', this)">
            Book Appointment
        </button>

        <button class="nav-btn <?php echo $active_tab === 'historyTab' ? 'active' : ''; ?>"
                onclick="switchTab('historyTab', this)">
            Medical History
        </button>

        <button class="nav-btn <?php echo $active_tab === 'profileTab' ? 'active' : ''; ?>"
                onclick="switchTab('profileTab', this)">
            My Profile
        </button>

        <a href="logout.php" class="nav-btn btn-logout">Logout</a>
    </div>
</header>

<div class="container">

    <?php if ($success_msg !== ''): ?>
        <div class="alert-success">
            <?php echo htmlspecialchars($success_msg); ?>
        </div>
    <?php endif; ?>

    <?php if ($error_msg !== ''): ?>
        <div class="alert-error">
            <?php echo htmlspecialchars($error_msg); ?>
        </div>
    <?php endif; ?>


    <!-- TAB 1: APPOINTMENT STATUS -->
    <div id="statusTab"
         class="tab-panel <?php echo $active_tab === 'statusTab' ? 'active' : ''; ?>">

        <div class="welcome-card">
            <h2 style="color:#0284c7; font-size:1.6rem; margin-bottom:5px;">
                Welcome, <?php echo htmlspecialchars($patient_name); ?>!
            </h2>
            <p style="color:#64748b;">
                Manage your appointments and medical records seamlessly.
            </p>
        </div>

        <div class="card">
            <h2 style="font-size:1.35rem; margin-bottom:1rem;">My Appointments</h2>

            <?php if (!empty($my_appointments)): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Appointment</th>
                                <th>Doctor</th>
                                <th>Date & Time</th>
                                <th>Reason</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php $display_number = 1; ?>
                        <?php foreach ($my_appointments as $app): ?>
                            <tr>
                                <td><?php echo $display_number++; ?></td>

                                <td>
                                    Dr. <?php echo htmlspecialchars($app['doctor_name']); ?>
                                </td>

                                <td>
                                    <?php
                                    $dt = $app['appointment_date'] . ' ' . $app['appointment_time'];
                                    echo date('M d, Y \a\t h:i A', strtotime($dt));
                                    ?>
                                </td>

                                <td><?php echo htmlspecialchars($app['reason'] ?? 'N/A'); ?></td>

                                <td>
                                    <?php
                                    $st = strtolower($app['status'] ?? 'pending');
                                    $badge = 'status-pending';

                                    if ($st === 'confirmed') {
                                        $badge = 'status-confirmed';
                                    } elseif ($st === 'cancelled') {
                                        $badge = 'status-cancelled';
                                    }
                                    ?>

                                    <span class="status-badge <?php echo $badge; ?>">
                                        <?php echo htmlspecialchars(ucfirst($app['status'] ?? 'Pending')); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="color:#64748b;">No appointments found.</p>
            <?php endif; ?>
        </div>
    </div>


    <!-- TAB 2: BOOK APPOINTMENT -->
    <div id="bookTab"
         class="tab-panel <?php echo $active_tab === 'bookTab' ? 'active' : ''; ?>">

        <div class="card">
            <h2 style="font-size:1.35rem; margin-bottom:1.25rem;">
                Book New Appointment
            </h2>

            <form action="patient-dashboard.php" method="POST">
                <input type="hidden" name="book_appointment" value="1">

                <div class="form-group">
                    <label for="doctor_id">Select Doctor *</label>

                    <select name="doctor_id" id="doctor_id" class="form-control" required>
                        <option value="">-- Choose Doctor --</option>

                        <?php foreach ($doctors as $doc): ?>
                            <option value="<?php echo (int)$doc['id']; ?>">
                                Dr. <?php echo htmlspecialchars($doc['username']); ?> -
                                <?php
                                echo htmlspecialchars(
                                    !empty($doc['specialization'])
                                        ? $doc['specialization']
                                        : 'General Physician'
                                );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="appointment_date">Appointment Date *</label>

                    <input type="date"
                           name="appointment_date"
                           id="appointment_date"
                           class="form-control"
                           min="<?php echo $today; ?>"
                           max="<?php echo $tomorrow; ?>"
                           required>
                    <small style="color:#64748b;">
                        You can book only for today or tomorrow.
                    </small>
                </div>

                <div class="form-group">
                    <label for="appointment_time">Appointment Time *</label>

                    <select name="appointment_time"
                            id="appointment_time"
                            class="form-control"
                            required>
                        <option value="">-- Select Time --</option>

                        <optgroup label="Morning / Afternoon (9 AM - 2 PM)">
                            <?php for ($hour = 9; $hour <= 14; $hour++): ?>
                                <option value="<?php echo sprintf('%02d:00:00', $hour); ?>">
                                    <?php echo date('g:i A', strtotime(sprintf('%02d:00:00', $hour))); ?>
                                </option>
                            <?php endfor; ?>
                        </optgroup>

                        <optgroup label="Evening (3 PM - 9 PM)">
                            <?php for ($hour = 15; $hour <= 21; $hour++): ?>
                                <option value="<?php echo sprintf('%02d:00:00', $hour); ?>">
                                    <?php echo date('g:i A', strtotime(sprintf('%02d:00:00', $hour))); ?>
                                </option>
                            <?php endfor; ?>
                        </optgroup>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reason">Reason for Visit / Symptoms *</label>

                    <textarea name="reason"
                              id="reason"
                              class="form-control"
                              rows="3"
                              placeholder="Describe symptoms or reason for appointment..."
                              required></textarea>
                </div>

                <button type="submit" class="btn-save">Confirm Booking</button>
            </form>
        </div>
    </div>


    <!-- TAB 3: MEDICAL HISTORY -->
    <div id="historyTab"
         class="tab-panel <?php echo $active_tab === 'historyTab' ? 'active' : ''; ?>">

        <div class="card">
            <h2 style="font-size:1.35rem; margin-bottom:1rem;">
                Medical History & Records
            </h2>

            <?php if (!empty($medical_records)): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Doctor</th>
                                <th>Diagnosis</th>
                                <th>Treatment</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($medical_records as $rec): ?>
                            <tr>
                                <td>
                                    <?php echo date('M d, Y', strtotime($rec['record_date'])); ?>
                                </td>

                                <td>
                                    Dr. <?php echo htmlspecialchars($rec['doctor_name']); ?>
                                </td>

                                <td>
                                    <?php echo nl2br(htmlspecialchars($rec['diagnosis'] ?? 'N/A')); ?>
                                </td>

                                <td>
                                    <?php
                                    echo nl2br(
                                        htmlspecialchars(
                                            !empty($rec['treatment']) ? $rec['treatment'] : 'N/A'
                                        )
                                    );
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p style="color:#64748b;">
                    No medical history records available yet.
                </p>
            <?php endif; ?>
        </div>
    </div>


    <!-- TAB 4: MY PROFILE -->
    
<!-- TAB 4: MY PROFILE -->
<div id="profileTab" class="tab-panel <?php echo $active_tab === 'profileTab' ? 'active' : ''; ?>">
  <div class="card">

    <?php if (!$show_profile_form): ?>

      <h2 style="font-size:1.35rem; margin-bottom:8px;">My Profile</h2>
      <p style="color:#64748b; margin-bottom:20px;">Your personal information</p>

      <div class="form-group">
        <label>Age</label>
        <p><?php echo htmlspecialchars((string)$profile['age']); ?></p>
      </div>

      <div class="form-group">
        <label>Gender</label>
        <p><?php echo htmlspecialchars($profile['gender']); ?></p>
      </div>

      <div class="form-group">
        <label>Address</label>
        <p><?php echo htmlspecialchars($profile['address']); ?></p>
      </div>

      <div class="form-group">
        <label>Emergency Contact</label>
        <p><?php echo htmlspecialchars($profile['emergency_contact']); ?></p>
      </div>

      <div class="form-group">
        <label>Insurance Details</label>
        <p><?php echo !empty($profile['insurance_details'])
          ? htmlspecialchars($profile['insurance_details'])
          : 'Not provided'; ?></p>
      </div>

      <button type="button" class="btn-save" onclick="editProfile(true)">
        Edit Profile
      </button>

    <?php endif; ?>

    <div id="profileForm" style="<?php echo $show_profile_form ? '' : 'display:none;'; ?>">

      <h2 style="font-size:1.35rem; margin-bottom:8px;">
        <?php echo $show_profile_form && !empty($profile['age']) ? 'Edit Profile' : 'Edit Your Profile'; ?>
      </h2>

      <form action="patient-dashboard.php" method="POST">
        <input type="hidden" name="update_profile" value="1">

        <div class="form-group">
          <label for="profile_age">Age *</label>
          <input type="number" id="profile_age" name="age"
            class="form-control" min="1" max="100" step="1"
            required value="<?php echo htmlspecialchars((string)$profile['age']); ?>">
        </div>

        <div class="form-group">
          <label for="profile_gender">Gender *</label>
          <select id="profile_gender" name="gender" class="form-control" required>
            <option value="">-- Select Gender --</option>
            <?php foreach (['Male', 'Female', 'Other', 'Prefer not to say'] as $g): ?>
              <option value="<?php echo htmlspecialchars($g); ?>"
                <?php echo $profile['gender'] === $g ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($g); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="profile_address">Address *</label>
          <textarea id="profile_address" name="address" class="form-control"
            rows="3" required><?php echo htmlspecialchars((string)$profile['address']); ?></textarea>
        </div>

        <div class="form-group">
          <label for="profile_emergency">Emergency Contact *</label>
          <input type="tel" id="profile_emergency" name="emergency_contact"
            class="form-control" maxlength="10" minlength="10"
            pattern="[0-9]{10}" inputmode="numeric" required
            value="<?php echo htmlspecialchars((string)$profile['emergency_contact']); ?>">
        </div>

        <div class="form-group">
          <label for="profile_insurance">Insurance Details (Optional)</label>
          <textarea id="profile_insurance" name="insurance_details"
            class="form-control" rows="3"><?php echo htmlspecialchars((string)$profile['insurance_details']); ?></textarea>
        </div>

        <button type="submit" class="btn-save">Save Changes</button>

        <?php if (!empty($profile['age'])): ?>
          <button type="button" class="nav-btn" onclick="editProfile(false)">
            Cancel
          </button>
        <?php endif; ?>

      </form>
    </div>

  </div>
</div>

<script>
function switchTab(tabId, element) {
    document.querySelectorAll('.tab-panel').forEach(panel => {
        panel.classList.remove('active');
    });

    document.querySelectorAll('.brand-right .nav-btn').forEach(button => {
        button.classList.remove('active');
    });

    document.getElementById(tabId).classList.add('active');
    element.classList.add('active');
}

function editProfile(showForm) {
    document.getElementById('profileForm').style.display =
        showForm ? 'block' : 'none';

    document.getElementById('profileDetails').style.display =
        showForm ? 'none' : 'block';
}

</script>

</body>
</html>