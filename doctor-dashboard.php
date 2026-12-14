<?php
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once 'config/db.php';

// Auth Check for Doctor
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['role'] ?? '') !== 'doctor') {
    header("Location: index.php");
    exit();
}

$doctor_id   = (int)$_SESSION['user_id'];
$doctor_name = $_SESSION['username'] ?? 'Doctor';
$success_msg = '';
$error_msg   = '';

// 1. Handle Status Update (Confirmed / Pending / Cancelled)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {

    $appointment_id = intval($_POST['appointment_id']);
    $new_status     = trim($_POST['status']);

    $stmt = $conn->prepare(
        "UPDATE appointments
         SET status = ?
         WHERE id = ? AND doctor_id = ?"
    );

    if ($stmt) {

        $stmt->bind_param(
            "sii",
            $new_status,
            $appointment_id,
            $doctor_id
        );

        if ($stmt->execute()) {
            $success_msg = "Appointment status updated successfully!";
        } else {
            $error_msg = "Failed to update status: " . $stmt->error;
        }

        $stmt->close();

    } else {
        $error_msg = "Database query error: " . $conn->error;
    }
}


// 2. Handle Patient Record Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_record'])) {

    $appointment_id = intval($_POST['appointment_id']);
    $diagnosis      = trim($_POST['diagnosis']);
    $treatment      = trim($_POST['treatment']);

    // Verify that the appointment belongs to the logged-in doctor
    $p_stmt = $conn->prepare(
        "SELECT patient_id, doctor_id
         FROM appointments
         WHERE id = ? AND doctor_id = ?"
    );

    if ($p_stmt) {

        $p_stmt->bind_param(
            "ii",
            $appointment_id,
            $doctor_id
        );

        $p_stmt->execute();

        $p_res = $p_stmt
            ->get_result()
            ->fetch_assoc();

        $p_stmt->close();


        if ($p_res) {

            // Save diagnosis in appointments table
            // Keeping this because your current project already uses
            // the diagnosis column in appointments.
            $stmt = $conn->prepare(
                "UPDATE appointments
                 SET diagnosis = ?
                 WHERE id = ? AND doctor_id = ?"
            );

            if ($stmt) {

                $stmt->bind_param(
                    "sii",
                    $diagnosis,
                    $appointment_id,
                    $doctor_id
                );

                $stmt->execute();
                $stmt->close();
            }


            // Insert diagnosis + treatment into patient_records
            $patient_id = (int)$p_res['patient_id'];
            $record_doctor_id = (int)$p_res['doctor_id'];
            $today = date('Y-m-d');

            $rec_stmt = $conn->prepare(
                "INSERT INTO patient_records
                (patient_id, doctor_id, diagnosis, treatment, record_date)
                VALUES (?, ?, ?, ?, ?)"
            );

            if ($rec_stmt) {

                $rec_stmt->bind_param(
                    "iisss",
                    $patient_id,
                    $record_doctor_id,
                    $diagnosis,
                    $treatment,
                    $today
                );

                if ($rec_stmt->execute()) {

                    $success_msg =
                        "Patient record saved successfully!";

                } else {

                    $error_msg =
                        "Failed to save patient record: " .
                        $rec_stmt->error;
                }

                $rec_stmt->close();

            } else {

                $error_msg =
                    "Patient record query error: " .
                    $conn->error;
            }

        } else {

            $error_msg =
                "Invalid appointment selected.";
        }

    } else {

        $error_msg =
            "Database query error: " .
            $conn->error;
    }
}


// 3. Fetch appointments assigned to the logged-in doctor.
// appointments.doctor_id stores users.id, while doctors.user_id links
// the doctor's profile to that same users.id.
$appointments = [];

$sql = "
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        a.diagnosis,
        COALESCE(p.username, 'Patient') AS patient_name
    FROM appointments a
    INNER JOIN users d ON a.doctor_id = d.id AND d.role = 'doctor'
    LEFT JOIN doctors dp ON dp.user_id = d.id
    LEFT JOIN users p ON a.patient_id = p.id AND p.role = 'patient'
    WHERE a.doctor_id = ?
    ORDER BY
    CASE
        WHEN LOWER(a.status) = 'pending' THEN 0
        ELSE 1
    END,
    a.appointment_date ASC,
    a.appointment_time ASC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Appointment query prepare failed: " . $conn->error);
}

$stmt->bind_param("i", $doctor_id);

if (!$stmt->execute()) {
    die("Appointment query execute failed: " . $stmt->error);
}

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $appointments[$row['id']] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

  <meta charset="UTF-8">

  <meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
  >

  <title>Doctor Dashboard - Ruby Hall Clinic</title>


  <style>

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }


    body {
      background-color: #f8fafc;
      color: #0f172a;
    }


    .dashboard-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #ffffff;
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
      text-transform: uppercase;
      letter-spacing: 0.8px;
      display: block;
      margin-bottom: 2px;
    }


    .brand-title {
      font-size: 1.35rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1;
      margin: 0;
    }


    .brand-right {
      display: flex;
      align-items: center;
      gap: 10px;
    }


    .nav-btn {
      padding: 8px 16px;
      border-radius: 6px;
      font-size: 0.88rem;
      font-weight: 600;
      cursor: pointer;
      border: 1px solid #0284c7;
      background-color: transparent;
      color: #0284c7;
      text-decoration: none;
      transition: all 0.2s ease;
    }


    .nav-btn:hover {
      background-color: #f0f9ff;
    }


    .nav-btn.active {
      background-color: #0284c7;
      color: #ffffff;
    }


    .btn-logout {
      background-color: #ef4444;
      color: #ffffff;
      border-color: #ef4444;
    }


    .btn-logout:hover {
      background-color: #dc2626;
    }


    .container {
      max-width: 1000px;
      margin: 2rem auto;
      padding: 0 1rem;
    }


    .welcome-card {
      background: #ffffff;
      border-radius: 12px;
      padding: 1.5rem 2rem;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
      margin-bottom: 1.5rem;
      text-align: center;
    }


    .card {
      background: #ffffff;
      border-radius: 12px;
      padding: 2rem;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
    }


    .tab-panel {
      display: none;
    }


    .tab-panel.active {
      display: block;
    }


    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 1rem;
    }


    th,
    td {
      padding: 12px;
      text-align: left;
      border-bottom: 1px solid #e2e8f0;
      font-size: 0.9rem;
    }


    th {
      background-color: #f1f5f9;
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
      background-color: #dcfce7;
      color: #166534;
    }


    .status-pending {
      background-color: #fef3c7;
      color: #92400e;
    }


    .status-cancelled {
      background-color: #fee2e2;
      color: #991b1b;
    }


    .select-status,
    .form-control {
      padding: 8px 12px;
      border-radius: 6px;
      border: 1px solid #cbd5e1;
      font-size: 0.88rem;
      outline: none;
      width: 100%;
    }


    .btn-save {
      background-color: #0284c7;
      color: #ffffff;
      border: none;
      padding: 8px 16px;
      border-radius: 6px;
      font-weight: 600;
      font-size: 0.88rem;
      cursor: pointer;
    }


    .btn-save:hover {
      background-color: #0369a1;
    }


    .alert-success {
      background-color: #dcfce7;
      border: 1px solid #86efac;
      color: #166534;
      padding: 12px 16px;
      border-radius: 8px;
      margin-bottom: 1.25rem;
      text-align: center;
    }


    .alert-error {
      background-color: #fee2e2;
      border: 1px solid #f87171;
      color: #991b1b;
      padding: 12px 16px;
      border-radius: 8px;
      margin-bottom: 1.25rem;
      text-align: center;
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

  </style>

</head>


<body>


  <header class="dashboard-header">

    <div class="brand-left">

      <img
        src="images/ruby-hall-logo.png"
        alt="Ruby Hall Logo"
        class="brand-logo"
        onerror="this.style.display='none'"
      >


      <div>

        <span class="brand-subtitle">
          GRANT MEDICAL FOUNDATION
        </span>

        <h1 class="brand-title">
          Ruby Hall Clinic
        </h1>

      </div>

    </div>


    <div class="brand-right">

      <button
        class="nav-btn active"
        onclick="switchTab('scheduleTab', this)"
      >
        Today's Schedule
      </button>


      <button
        class="nav-btn"
        onclick="switchTab('recordTab', this)"
      >
        Update Patient Record
      </button>


      <a
        href="logout.php"
        class="nav-btn btn-logout"
      >
        Logout
      </a>

    </div>

  </header>


  <div class="container">


    <!-- TAB 1: TODAY'S SCHEDULE -->

    <div
      id="scheduleTab"
      class="tab-panel active"
    >


      <?php if (!empty($success_msg)): ?>

        <div class="alert-success">

          <?php
            echo htmlspecialchars($success_msg);
          ?>

        </div>

      <?php endif; ?>


      <?php if (!empty($error_msg)): ?>

        <div class="alert-error">

          <?php
            echo htmlspecialchars($error_msg);
          ?>

        </div>

      <?php endif; ?>


      <div class="welcome-card">

        <h2
          style="
            color: #0284c7;
            font-size: 1.6rem;
            margin-bottom: 4px;
          "
        >

          Welcome, Dr.
          <?php
            echo htmlspecialchars($doctor_name);
          ?>!

        </h2>


        <p
          style="
            color: #64748b;
            font-size: 0.95rem;
          "
        >
          Access your doctor portal and daily appointments schedule.
        </p>

      </div>


      <div class="card">

        <h2
          style="
            font-size: 1.35rem;
            color: #0f172a;
            margin-bottom: 1rem;
          "
        >
          Appointments Schedule
        </h2>


        <?php if (!empty($appointments)): ?>


          <table>

            <thead>

              <tr>

                <th>Appointment</th>

                <th>Date & Time</th>

                <th>Patient Name</th>

                <th>Reason</th>

                <th>Status</th>

                <th>Action</th>

              </tr>

            </thead>


            <tbody>


              <?php $display_number = 1; ?>


              <?php foreach ($appointments as $app): ?>


                <tr>


                  <td>

                    <?php
                      echo $display_number;
                    ?>

                  </td>


                  <td>

                    <?php

                      $date_str =
                        $app['appointment_date'] .
                        ' ' .
                        $app['appointment_time'];

                      echo date(
                        'M d, Y \a\t h:i A',
                        strtotime($date_str)
                      );

                    ?>

                  </td>


                  <td>

                    <?php
                      echo htmlspecialchars(
                        $app['patient_name']
                      );
                    ?>

                  </td>


                  <td>

                    <?php
                      echo htmlspecialchars(
                        $app['reason'] ?? 'N/A'
                      );
                    ?>

                  </td>


                  <td>


                    <?php

                      $st = strtolower(
                        $app['status'] ?? 'pending'
                      );

                      $badge_class =
                        'status-pending';


                      if ($st === 'confirmed') {
                          $badge_class =
                            'status-confirmed';
                      }


                      if ($st === 'cancelled') {
                          $badge_class =
                            'status-cancelled';
                      }

                    ?>


                    <span
                      class="status-badge <?php echo $badge_class; ?>"
                    >

                      <?php

                        echo ucfirst(
                          htmlspecialchars(
                            $app['status'] ??
                            'Pending'
                          )
                        );

                      ?>

                    </span>


                  </td>


                  <td>


                    <form
                      action="doctor-dashboard.php"
                      method="POST"
                      style="
                        display: flex;
                        gap: 6px;
                        align-items: center;
                      "
                    >


                      <input
                        type="hidden"
                        name="update_status"
                        value="1"
                      >


                      <input
                        type="hidden"
                        name="appointment_id"
                        value="<?php echo $app['id']; ?>"
                      >


                      <select
                        name="status"
                        class="select-status"
                        style="width: auto;"
                      >

                        <option
                          value="Confirmed"
                          <?php
                            echo (
                              $app['status'] ===
                              'Confirmed'
                            )
                            ? 'selected'
                            : '';
                          ?>
                        >
                          Confirmed
                        </option>


                        <option
                          value="Pending"
                          <?php
                            echo (
                              $app['status'] ===
                              'Pending'
                            )
                            ? 'selected'
                            : '';
                          ?>
                        >
                          Pending
                        </option>


                        <option
                          value="Cancelled"
                          <?php
                            echo (
                              $app['status'] ===
                              'Cancelled'
                            )
                            ? 'selected'
                            : '';
                          ?>
                        >
                          Cancelled
                        </option>

                      </select>


                      <button
                        type="submit"
                        class="btn-save"
                      >
                        Save
                      </button>

                    </form>

                  </td>

                </tr>


                <?php
                  $display_number++;
                ?>


              <?php endforeach; ?>


            </tbody>

          </table>


        <?php else: ?>


          <p
            style="
              color: #64748b;
              margin-top: 0.5rem;
            "
          >
            No appointments scheduled.
          </p>


        <?php endif; ?>

      </div>

    </div>


    <!-- TAB 2: UPDATE PATIENT RECORD -->

    <div
      id="recordTab"
      class="tab-panel"
    >


      <div class="card">


        <h2
          style="
            font-size: 1.35rem;
            color: #0f172a;
            margin-bottom: 1rem;
          "
        >
          Update Patient Record
        </h2>


        <?php if (!empty($appointments)): ?>


          <form
            action="doctor-dashboard.php"
            method="POST"
          >


            <input
              type="hidden"
              name="save_record"
              value="1"
            >


            <div class="form-group">


              <label for="appointment_id">
                Select Patient Appointment
              </label>


              <select
                name="appointment_id"
                id="appointment_id"
                class="form-control"
                required
              >


                <option value="">
                  -- Choose Patient --
                </option>


                <?php
                  $record_number = 1;
                ?>


                <?php foreach ($appointments as $app): ?>


                  <option
                    value="<?php echo $app['id']; ?>"
                  >

                    <?php
                      echo $record_number;
                    ?>

                    -

                    <?php
                      echo htmlspecialchars(
                        $app['patient_name']
                      );
                    ?>

                    (<?php
                      echo $app['appointment_date'];
                    ?>)

                  </option>


                  <?php
                    $record_number++;
                  ?>


                <?php endforeach; ?>


              </select>

            </div>


            <div class="form-group">


              <label for="diagnosis">
                Diagnosis
              </label>


              <textarea
                id="diagnosis"
                name="diagnosis"
                class="form-control"
                rows="3"
                placeholder="Enter the patient's diagnosis or medical condition..."
                required
              ></textarea>


            </div>


            <div class="form-group">


              <label for="treatment">
                Treatment
              </label>


              <textarea
                id="treatment"
                name="treatment"
                class="form-control"
                rows="3"
                placeholder="Enter prescribed medicines or treatment instructions..."
                required
              ></textarea>


            </div>


            <button
              type="submit"
              class="btn-save"
            >
              Save Patient Record
            </button>


          </form>


        <?php else: ?>


          <p style="color: #64748b;">

            No active appointments available for patient records.

          </p>


        <?php endif; ?>


      </div>

    </div>

  </div>


  <script>

    function switchTab(tabId, element) {

      const panels =
        document.querySelectorAll('.tab-panel');

      panels.forEach(panel => {

        panel.classList.remove('active');

      });


      const buttons =
        document.querySelectorAll('.nav-btn');

      buttons.forEach(btn => {

        btn.classList.remove('active');

      });


      document
        .getElementById(tabId)
        .classList.add('active');


      element.classList.add('active');

    }

  </script>


</body>

</html>