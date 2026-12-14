<?php
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once "config/db.php";

// Security check: ensure only Admin can view this page
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Set admin username variable
$admin_username = $_SESSION['username'] ?? 'Admin';

$user_message = '';
$user_error = '';
$record_message = '';
$record_error = '';

// Handle saving/updating patient record
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_patient_record'])) {
    $patient_id      = intval($_POST['patient_id']);
    $medical_history = trim($_POST['medical_history']);
    $diagnosis       = trim($_POST['diagnosis']);
    $treatment       = trim($_POST['treatment']);
    $doctor_id       = $_SESSION['user_id'];
    $record_date     = date('Y-m-d');

    if (!empty($patient_id) && !empty($diagnosis)) {
        $stmt = $conn->prepare("INSERT INTO patient_records (patient_id, doctor_id, medical_history, diagnosis, treatment, record_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iissss", $patient_id, $doctor_id, $medical_history, $diagnosis, $treatment, $record_date);
        
        if ($stmt->execute()) {
            $record_message = "Patient medical record saved successfully!";
        } else {
            $record_error = "Error saving record: " . $conn->error;
        }
        $stmt->close();
    } else {
        $record_error = "Please select a patient and enter a diagnosis.";
    }
}

// Handle Doctor Account Creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_doctor'])) {
    $username       = trim($_POST['doc_username']);
    $email          = trim($_POST['doc_email']);
    $mobile         = trim($_POST['doc_mobile']);
    $address        = trim($_POST['doc_address'] ?? '');
    $specialization = trim($_POST['doc_specialization']);
    $raw_password   = $_POST['doc_password'];

    if (!empty($username) && !empty($email) && !empty($mobile) && !empty($raw_password)) {
        $role = 'doctor';
        $hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);
        
        $stmt = $conn->prepare("INSERT INTO users (username, email, mobile, password, role, specialization) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $username, $email, $mobile, $hashed_password, $role, $specialization);

        if ($stmt->execute()) {
          $doctor_user_id = $stmt->insert_id;
          $doctor_stmt = $conn->prepare("INSERT INTO doctors (user_id, address) VALUES (?, ?)");
          $doctor_stmt->bind_param("is", $doctor_user_id, $address);
          if ($doctor_stmt->execute()) {
            $user_message = "Doctor account created successfully!";
            } else {
              $user_error = "Doctor account created, but profile could not be saved: " . $doctor_stmt->error;
              }
              $doctor_stmt->close();
              } else {
                $user_error = "Could not create doctor account: " . $stmt->error;
              }
        $stmt->close();
    } else {
        $user_error = "Please fill in all required fields.";
    }
}

// Handle User Deletion
if (isset($_GET['delete_id'])) {
    $delete_id = intval($_GET['delete_id']);
    if ($delete_id != $_SESSION['user_id']) {
        $del_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $del_stmt->bind_param("i", $delete_id);
        $del_stmt->execute();
        $del_stmt->close();
        header("Location: admin-dashboard.php?tab=users");
        exit();
    }
}
// Get doctor details for editing
$edit_doctor = null;

if (isset($_GET['edit_doctor_id'])) {

    $edit_id = (int)$_GET['edit_doctor_id'];

    $edit_stmt = $conn->prepare("
        SELECT u.id, u.username, u.email, u.mobile,
               u.specialization, d.address
        FROM users u
        LEFT JOIN doctors d ON u.id = d.user_id
        WHERE u.id = ? AND LOWER(u.role) = 'doctor'
    ");

    $edit_stmt->bind_param("i", $edit_id);
    $edit_stmt->execute();

    $edit_doctor = $edit_stmt->get_result()->fetch_assoc();

    $edit_stmt->close();
}


// Update doctor details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_doctor'])) {

    $doctor_id = (int)$_POST['doctor_id'];
    $username = trim($_POST['doc_username']);
    $email = trim($_POST['doc_email']);
    $mobile = trim($_POST['doc_mobile']);
    $specialization = trim($_POST['doc_specialization']);
    $address = trim($_POST['doc_address']);

    // Make sure this ID belongs to a doctor
    $check_stmt = $conn->prepare(
        "SELECT id FROM users WHERE id = ? AND LOWER(role) = 'doctor'"
    );
    $check_stmt->bind_param("i", $doctor_id);
    $check_stmt->execute();

    $doctor_exists = $check_stmt->get_result()->num_rows > 0;
    $check_stmt->close();

    if ($doctor_exists) {

        $update_stmt = $conn->prepare("
            UPDATE users
            SET username = ?, email = ?, mobile = ?, specialization = ?
            WHERE id = ?
        ");

        $update_stmt->bind_param(
            "ssssi",
            $username,
            $email,
            $mobile,
            $specialization,
            $doctor_id
        );

        if ($update_stmt->execute()) {

            // Check whether a doctors-table row already exists
            $check_profile = $conn->prepare(
                "SELECT id FROM doctors WHERE user_id = ?"
            );
            $check_profile->bind_param("i", $doctor_id);
            $check_profile->execute();

            $profile_exists = $check_profile->get_result()->num_rows > 0;
            $check_profile->close();

            if ($profile_exists) {

                $address_stmt = $conn->prepare(
                    "UPDATE doctors SET address = ? WHERE user_id = ?"
                );
                $address_stmt->bind_param("si", $address, $doctor_id);

            } else {

                $address_stmt = $conn->prepare(
                    "INSERT INTO doctors (user_id, address) VALUES (?, ?)"
                );
                $address_stmt->bind_param("is", $doctor_id, $address);
            }

            if ($address_stmt->execute()) {
                $user_message = "Doctor details updated successfully!";
            } else {
                $user_error = "Could not update doctor address: " . $address_stmt->error;
            }

            $address_stmt->close();

        } else {
            $user_error = "Could not update doctor details: " . $update_stmt->error;
        }

        $update_stmt->close();

    } else {
        $user_error = "Invalid doctor account.";
    }
}

// Fetch Stats for View Reports
$patient_count = $conn->query("SELECT COUNT(*) AS count FROM users WHERE role = 'patient'")->fetch_assoc()['count'];
$doctor_count  = $conn->query("SELECT COUNT(*) AS count FROM users WHERE role = 'doctor'")->fetch_assoc()['count'];
$total_users   = $conn->query("SELECT COUNT(*) AS count FROM users")->fetch_assoc()['count'];

// Fetch all registered users for table view
$users_result = $conn->query("SELECT id, username, email, role, specialization FROM users ORDER BY id DESC");

// Fetch patients for dropdown
$patients_result = $conn->query("SELECT id, username, email FROM users WHERE role = 'patient' ORDER BY username ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard - Ruby Hall Clinic</title>
  <link rel="stylesheet" href="css/style.css">
  <style>
    .tab-content { display: none; }
    .tab-content.active-tab { display: block; }
    
    .stat-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 1.5rem; text-align: center; }
    .stat-card h4 { color: #64748b; font-size: 0.9rem; margin-bottom: 0.5rem; }
    .stat-card p { font-size: 2rem; font-weight: bold; color: #0284c7; margin: 0; }

    /* Custom Scrollable Table for large user lists */
    .table-container {
      max-height: 420px;
      overflow-y: auto;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
    }
    .table-container table {
      width: 100%;
      border-collapse: collapse;
    }
    .table-container th {
      position: sticky;
      top: 0;
      background-color: #f1f5f9;
      z-index: 2;
      box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }
  </style>
</head>
<body>

  <header>
    <div class="brand-left" style="display: flex; align-items: center; gap: 12px;">
        <img src="images/ruby-hall-logo.png" alt="Ruby Hall Logo" class="brand-logo" style="height: 44px; width: auto;" onerror="this.style.display='none'">
        <div>
            <span style="font-size: 0.68rem; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; display: block; margin-bottom: 2px;">
                GRANT MEDICAL FOUNDATION
            </span>
            <h1 style="font-size: 1.35rem; font-weight: 800; color: #0f172a; line-height: 1; margin: 0;">
                Ruby Hall Clinic
            </h1>
        </div>
    </div>
    
    <nav class="nav-menu">
      <a href="#" id="btn-stats" class="active" onclick="showTab('reports-tab', this)">View Reports</a>
      <a href="#" id="btn-users" onclick="showTab('users-tab', this)">Manage Users</a>
      <a href="#" id="btn-records" onclick="showTab('records-tab', this)">Patient Records</a>
      <a href="logout.php" class="btn-nav" style="background-color: #ef4444; color: white; padding: 0.5rem 1rem; border-radius: 6px; text-decoration: none;">Logout</a>
    </nav>
  </header>

  <div class="container" style="margin-top: 2rem; max-width: 1000px;">

    <!-- TAB 1: REPORTS -->
<div id="reports-tab" class="tab-content active-tab">
  
  <!-- Hero Card with Hospital Building Background Banner -->
  <div class="card reports-hero" style="margin-bottom: 1.5rem; position: relative; overflow: hidden; background: linear-gradient(90deg, #ffffff 45%, rgba(255,255,255,0.85) 75%, rgba(255,255,255,0.3) 100%), url('images/hospital-building.jpg') center/cover no-repeat; border-left: 5px solid #0284c7; min-height: 120px; display: flex; flex-direction: column; justify-content: center; padding: 1.75rem 2rem;">
    <h2 style="margin: 0 0 0.35rem 0; font-size: 1.6rem; color: #0f172a; font-weight: 700; position: relative; z-index: 2;">System Administrator Dashboard</h2>
    <p style="color: #475569; margin: 0; font-size: 1rem; font-weight: 500; position: relative; z-index: 2;">Welcome back, <?php echo htmlspecialchars($admin_username); ?>!</p>
  </div>

  <!-- Reports Section -->
  <div class="card">
    <h3 style="margin-bottom: 1.5rem; font-size: 1.2rem; color: #0f172a;">Hospital System Overview</h3>
    
    <div style="display: flex; gap: 1.25rem; flex-wrap: wrap;">
      
      <!-- Card 1: Patients -->
      <div class="stat-card" style="flex: 1; min-width: 220px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1.25rem; display: flex; justify-content: space-between; align-items: center;">
        <div>
          <h4 style="color: #64748b; font-size: 0.85rem; margin: 0 0 0.5rem 0; text-transform: uppercase; letter-spacing: 0.5px;">Total Patients</h4>
          <p style="font-size: 2.2rem; font-weight: 800; color: #0284c7; margin: 0; line-height: 1;"><?php echo $patient_count; ?></p>
        </div>
        <div style="background: #f8fafc; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
          <img src="images/patient-icon.png" alt="Patient Record" style="width: 70; height: 70px; object-fit: contain;">
        </div>
      </div>

      <!-- Card 2: Doctors -->
      <div class="stat-card" style="flex: 1; min-width: 220px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1.25rem; display: flex; justify-content: space-between; align-items: center;">
        <div>
          <h4 style="color: #64748b; font-size: 0.85rem; margin: 0 0 0.5rem 0; text-transform: uppercase; letter-spacing: 0.5px;">Active Doctors</h4>
          <p style="font-size: 2.2rem; font-weight: 800; color: #0284c7; margin: 0; line-height: 1;"><?php echo $doctor_count; ?></p>
        </div>
        <div style="background: #e0e7ff; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
          <img src="images/doctor-icon.png" alt="Doctor Staff" style="width: 70px; height: 70px; object-fit: contain;">
        </div>
      </div>

      <!-- Card 3: Total Accounts -->
      <div class="stat-card" style="flex: 1; min-width: 220px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 1.25rem; display: flex; justify-content: space-between; align-items: center;">
        <div>
          <h4 style="color: #64748b; font-size: 0.85rem; margin: 0 0 0.5rem 0; text-transform: uppercase; letter-spacing: 0.5px;">Total Users</h4>
          <p style="font-size: 2.2rem; font-weight: 800; color: #0284c7; margin: 0; line-height: 1;"><?php echo $total_users; ?></p>
        </div>
        <div style="background: #f1f5f9; width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
          <img src="images/user-icon.png" alt="System Users" style="width: 70px; height: 70px; object-fit: contain;">
        </div>
      </div>

    </div>
  </div>

</div>
    <!-- TAB 2: MANAGE USERS -->
    <div id="users-tab" class="tab-content">
      
      <!-- Doctor Creation Form Card (Wide Landscape Grid Layout) -->
      <div class="card" style="margin-bottom: 2rem;">
        <h3 style="margin-bottom: 1rem;">Add New Doctor Account</h3>

        <?php if (!empty($user_message)): ?>
          <div class="alert-success" style="background: #dcfce7; color: #15803d; padding: 0.75rem 1rem; border-radius: 6px; border: 1px solid #bbf7d0; margin-bottom: 1rem;">
            <?php echo htmlspecialchars($user_message); ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($user_error)): ?>
          <div class="alert-error" style="background: #fee2e2; color: #b91c1c; padding: 0.75rem 1rem; border-radius: 6px; border: 1px solid #fca5a5; margin-bottom: 1rem;">
            <?php echo htmlspecialchars($user_error); ?>
          </div>
        <?php endif; ?>

        <form action="admin-dashboard.php" method="POST" autocomplete="off">
          <input type="hidden" name="create_doctor" value="1">
          
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Doctor Username</label>
              <input type="text" name="doc_username" placeholder="e.g. dr_mehta" required style="width: 100%; padding: 0.6rem; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px;">
            </div>
            
            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Doctor Email</label>
              <input type="email" name="doc_email" placeholder="mehta@rubyhall.com" required style="width: 100%; padding: 0.6rem; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px;">
            </div>

            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Mobile Number</label>
              <input type="text" name="doc_mobile" placeholder="10-digit mobile" required style="width: 100%; padding: 0.6rem; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px;">
            </div>

            <div class="form-group">
              <label>Address</label>
              <input type="text" name="doc_address"
              placeholder="Enter doctor's address" required>
            </div>

            <div class="form-group">
              <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Specialization</label>
              <select name="doc_specialization" style="width: 100%; padding: 0.6rem; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px;">
                <option value="General Medicine">General Medicine</option>
                <option value="Cardiology">Cardiology</option>
                <option value="Orthopedics">Orthopedics</option>
                <option value="Pediatrics">Pediatrics</option>
                <option value="Neurology">Neurology</option>
              </select>
            </div>
          </div>

          <div class="form-group" style="margin-bottom: 1.25rem;">
            <label style="font-weight: 600; font-size: 0.9rem; color: #334155;">Set Initial Password</label>
            <input type="password" name="doc_password" required style="width: 100%; padding: 0.6rem; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 6px;" autocomplete="new-password">
          </div>

          <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem; background: #0284c7; color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer;">Create Doctor Account</button>
        </form>
      </div>

      <!-- Registered System Users Table (Stacked vertically with internal scrollbar) -->
      <div class="card">
        <h3 style="margin-bottom: 1rem;">Registered System Users</h3>
        
        <div class="table-container">
          <table>
            <thead>
              <tr style="text-align: left; border-bottom: 2px solid #cbd5e1;">
                <th style="padding: 0.75rem;">ID</th>
                <th style="padding: 0.75rem;">User</th>
                <th style="padding: 0.75rem;">Role</th>
                <th style="padding: 0.75rem;">Specialization</th>
                <th style="padding: 0.75rem; text-align: center;">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($users_result && $users_result->num_rows > 0): ?>
                <?php while ($user_row = $users_result->fetch_assoc()): ?>
                  <tr style="border-bottom: 1px solid #e2e8f0;">
                    <td style="padding: 0.75rem;"><?php echo htmlspecialchars($user_row['id']); ?></td>
                    <td style="padding: 0.75rem;">
                      <div style="font-weight: 600; color: #1e293b;"><?php echo htmlspecialchars($user_row['username']); ?></div>
                      <div style="font-size: 0.8rem; color: #64748b;"><?php echo htmlspecialchars($user_row['email']); ?></div>
                    </td>
                    <td style="padding: 0.75rem;">
                      <span style="padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; background-color: <?php echo ($user_row['role'] === 'admin') ? '#dbeafe' : (($user_row['role'] === 'doctor') ? '#e0e7ff' : '#f3f4f6'); ?>; color: <?php echo ($user_row['role'] === 'admin') ? '#1e40af' : (($user_row['role'] === 'doctor') ? '#3730a3' : '#374151'); ?>;">
                        <?php echo htmlspecialchars($user_row['role']); ?>
                      </span>
                    </td>
                    <td style="padding: 0.75rem; color: #475569;"><?php echo htmlspecialchars($user_row['specialization'] ?: '-'); ?></td>
                    <td style="padding: 0.75rem; text-align: center;">
                      <?php if ($user_row['id'] == $_SESSION['user_id']): ?>
                        <span>(Current)</span>

<?php elseif (strtolower($user_row['role']) == 'doctor'): ?>

    <a href="admin-dashboard.php?edit_doctor_id=<?php echo $user_row['id']; ?>&tab=users">
        Edit
    </a>

    |
    <a href="admin-dashboard.php?delete_id=<?php echo $user_row['id']; ?>"
       onclick="return confirm('Are you sure you want to delete this doctor?');">
        Delete
    </a>

<?php else: ?>

    <a href="admin-dashboard.php?delete_id=<?php echo $user_row['id']; ?>"
       onclick="return confirm('Are you sure you want to delete this user?');">
        Delete
    </a>

<?php endif; ?>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" style="padding: 1rem; text-align: center; color: #64748b;">No users found in database.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
    <?php if ($edit_doctor): ?>

<div class="form-container">
    <h3>Edit Doctor Details</h3>

    <form method="POST" action="admin-dashboard.php?tab=users">

        <input type="hidden" name="doctor_id"
               value="<?php echo $edit_doctor['id']; ?>">

        <label>Username</label>
        <input type="text" name="doc_username"
               value="<?php echo htmlspecialchars($edit_doctor['username']); ?>"
               required>

        <label>Email</label>
        <input type="email" name="doc_email"
               value="<?php echo htmlspecialchars($edit_doctor['email']); ?>"
               required>

        <label>Mobile</label>
        <input type="text" name="doc_mobile"
               value="<?php echo htmlspecialchars($edit_doctor['mobile']); ?>"
               required>

        <label>Specialization</label>
        <input type="text" name="doc_specialization"
               value="<?php echo htmlspecialchars($edit_doctor['specialization']); ?>"
               required>

        <label>Address</label>
        <input type="text" name="doc_address"
               value="<?php echo htmlspecialchars($edit_doctor['address'] ?? ''); ?>"
               required>

        <button type="submit" name="update_doctor">
            Update Doctor
        </button>

        <a href="admin-dashboard.php?tab=users">Cancel</a>

    </form>
</div>

<?php endif; ?>

    <!-- TAB 3: PATIENT RECORDS -->
    <div id="records-tab" class="tab-content">
      <div class="card">
        <h3 style="margin-bottom: 0.5rem;">Add / Update Patient Record</h3>
        <p style="color: #64748b; margin-bottom: 1.5rem;">Select a patient from the database to record diagnosis and treatment details.</p>

        <?php if (!empty($record_message)): ?>
          <div class="alert-success" style="background: #dcfce7; color: #15803d; padding: 0.75rem 1rem; border-radius: 6px; border: 1px solid #bbf7d0; margin-bottom: 1rem;">
            <?php echo htmlspecialchars($record_message); ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($record_error)): ?>
          <div class="alert-error" style="background: #fee2e2; color: #b91c1c; padding: 0.75rem 1rem; border-radius: 6px; border: 1px solid #fca5a5; margin-bottom: 1rem;">
            <?php echo htmlspecialchars($record_error); ?>
          </div>
        <?php endif; ?>

        <form action="admin-dashboard.php" method="POST">
          <input type="hidden" name="save_patient_record" value="1">
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; color: #334155;">Select Patient</label>
            <select name="patient_id" required style="width: 100%; padding: 0.6rem; border: 1px solid #cbd5e1; border-radius: 6px;">
              <option value="">-- Choose Patient --</option>
              <?php while ($p = $patients_result->fetch_assoc()): ?>
                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['username']) . ' (' . htmlspecialchars($p['email']) . ')'; ?></option>
              <?php endwhile; ?>
            </select>
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; color: #334155;">Medical History</label>
            <textarea name="medical_history" placeholder="e.g. Previous surgeries, known allergies..." style="width: 100%; height: 80px; padding: 0.6rem; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;"></textarea>
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; color: #334155;">Diagnosis</label>
            <textarea name="diagnosis" required placeholder="Diagnosis details..." style="width: 100%; height: 80px; padding: 0.6rem; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;"></textarea>
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label style="font-weight: 600; color: #334155;">Treatment / Prescriptions</label>
            <textarea name="treatment" placeholder="Prescribed medicines and lifestyle advice..." style="width: 100%; height: 80px; padding: 0.6rem; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;"></textarea>
          </div>
          <button type="submit" class="btn btn-primary" style="padding: 0.75rem 1.5rem; background: #0284c7; color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer;">Save Patient Record</button>
        </form>
      </div>
    </div>

  </div>

  <footer style="text-align: center; margin-top: 3rem; padding: 1rem; color: #64748b;">
    <p>© 2026 Ruby Hall Clinic. All rights reserved.</p>
  </footer>

  <script>
    function showTab(tabId, element) {
      document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active-tab');
        tab.style.display = 'none';
      });
      document.querySelectorAll('.nav-menu a').forEach(btn => {
        if (!btn.classList.contains('btn-nav')) btn.classList.remove('active');
      });
      
      const targetTab = document.getElementById(tabId);
      if (targetTab) {
        targetTab.classList.add('active-tab');
        targetTab.style.display = 'block';
      }
      if (element) {
        element.classList.add('active');
      }
    }

    // Auto-switch tab based on URL param or actions performed
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'records' || <?php echo (!empty($record_message) || !empty($record_error)) ? 'true' : 'false'; ?>) {
      showTab('records-tab', document.getElementById('btn-records'));
    } else if (urlParams.get('tab') === 'users' || <?php echo (!empty($user_message) || !empty($user_error)) ? 'true' : 'false'; ?>) {
      showTab('users-tab', document.getElementById('btn-users'));
    } else {
      showTab('reports-tab', document.getElementById('btn-stats'));
    }
  </script>

</body>
</html>