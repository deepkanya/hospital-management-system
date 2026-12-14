<?php
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once 'config/db.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username         = trim($_POST['username']);
    $mobile           = trim($_POST['mobile']);
    $email            = trim($_POST['email']);
    $password         = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($username) || empty($mobile) || empty($email) || empty($password) || empty($confirm_password)) {
        $error_message = "All fields are required.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match.";
    } else {
        // 1. Check if Username is already taken
        $stmt_user = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt_user->bind_param("s", $username);
        $stmt_user->execute();
        $res_user = $stmt_user->get_result();

        // 2. Check if Email is already registered
        $stmt_email = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt_email->bind_param("s", $email);
        $stmt_email->execute();
        $res_email = $stmt_email->get_result();

        if ($res_user->num_rows > 0) {
            $error_message = "Username is not available.";
        } elseif ($res_email->num_rows > 0) {
            $error_message = "This email address is already registered.";
        } else {
            // Both are unique, proceed to hash password and register user
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'patient';

            $stmt = $conn->prepare("INSERT INTO users (username, mobile, email, password, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $mobile, $email, $hashed_password, $role);

            if ($stmt->execute()) {
                $_SESSION['user_id']  = $stmt->insert_id;
                $_SESSION['username'] = $username;
                $_SESSION['role']     = $role;

                header("Location: complete-profile.php");
                exit();
            } else {
                $error_message = "Registration failed: " . $conn->error;
            }
            $stmt->close();
        }

        $stmt_user->close();
        $stmt_email->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register - Ruby Hall Clinic</title>
  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    /* Full screen container */
    .hero-container {
      position: relative;
      width: 100vw;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: flex-start; /* Aligns form to the left */
      padding: 2rem 0 2rem 6%;
      overflow: hidden;
    }

    /* Fading background carousel images */
    .bg-slide {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background-size: cover;
      background-position: center;
      opacity: 0;
      transition: opacity 1.5s ease-in-out;
      z-index: 1;
    }

    .bg-slide.active {
      opacity: 1;
    }

    /* Dark Overlay */
    .overlay {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, rgba(15, 23, 42, 0.8) 0%, rgba(15, 23, 42, 0.35) 100%);
      z-index: 2;
    }

    /* Register Form Card on the Left */
    .register-card {
      position: relative;
      z-index: 3;
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(8px);
      padding: 2rem 2rem;
      border-radius: 16px;
      width: 100%;
      max-width: 420px;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
      border: 1px solid rgba(255, 255, 255, 0.4);
    }

    .brand-header {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 1.25rem;
    }

    .brand-logo {
      height: 44px;
      width: auto;
    }

    .brand-subtitle {
      font-size: 0.72rem;
      color: #64748b;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .brand-title {
      font-size: 1.3rem;
      font-weight: 800;
      color: #0f172a;
      line-height: 1.1;
    }

    .alert-error {
      background-color: #fee2e2;
      border: 1px solid #f87171;
      color: #991b1b;
      padding: 10px 14px;
      border-radius: 8px;
      font-size: 0.88rem;
      margin-bottom: 1rem;
    }

    .form-group {
      margin-bottom: 0.85rem;
    }

    .form-group label {
      display: block;
      font-size: 0.85rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 4px;
    }

    .form-group input {
      width: 100%;
      padding: 9px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      font-size: 0.9rem;
      outline: none;
      transition: border-color 0.2s;
    }

    .form-group input:focus {
      border-color: #0284c7;
    }

    .btn-submit {
      width: 100%;
      background: #0284c7;
      color: #ffffff;
      border: none;
      padding: 11px;
      border-radius: 8px;
      font-size: 0.98rem;
      font-weight: 700;
      cursor: pointer;
      margin-top: 0.5rem;
      transition: background 0.2s;
    }

    .btn-submit:hover {
      background: #0369a1;
    }

    .form-footer {
      margin-top: 1rem;
      text-align: center;
      font-size: 0.88rem;
      color: #64748b;
    }

    .form-footer a {
      color: #0284c7;
      text-decoration: none;
      font-weight: 600;
    }
  </style>
</head>
<body>

  <div class="hero-container">
    <!-- Background Carousel Images -->
    <div class="bg-slide active" style="background-image: url('images/img1.jpg');"></div>
    <div class="bg-slide" style="background-image: url('images/img2.jpg');"></div>
    <div class="bg-slide" style="background-image: url('images/img3.jpg');"></div>

    <!-- Dark Overlay -->
    <div class="overlay"></div>

    <!-- Registration Card -->
    <div class="register-card">
      <div class="brand-header">
        <img src="images/ruby-hall-logo.png" alt="Ruby Hall Clinic Logo" class="brand-logo" onerror="this.style.display='none'">
        <div>
          <div class="brand-subtitle">Grant Medical Foundation</div>
          <div class="brand-title">Ruby Hall Clinic</div>
        </div>
      </div>

      <h3 style="margin-bottom: 1rem; color: #0f172a; font-size: 1.2rem;">Patient Registration</h3>

      <?php if (!empty($error_message)): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error_message); ?></div>
      <?php endif; ?>

      <form action="register.php" method="POST" autocomplete="off">
        <div class="form-group">
          <label for="username">Name (Username)</label>
          <input type="text" name="username" id="username" placeholder="Enter full name or username" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="mobile">Mobile No</label>
          <input type="tel" name="mobile" id="mobile" placeholder="Enter 10-digit mobile number" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="email">Email ID</label>
          <input type="email" name="email" id="email" placeholder="Enter email address" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" name="password" id="password" placeholder="Enter password" required autocomplete="new-password">
        </div>

        <div class="form-group">
          <label for="confirm_password">Confirm Password</label>
          <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm password" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn-submit">Register Account</button>
      </form>

      <div class="form-footer">
        Already have an account? <a href="index.php">Login</a>
      </div>
    </div>
  </div>

  <!-- Background Cross-Fade Script -->
  <script>
    const slides = document.querySelectorAll('.bg-slide');
    let currentIndex = 0;

    setInterval(() => {
      slides[currentIndex].classList.remove('active');
      currentIndex = (currentIndex + 1) % slides.length;
      slides[currentIndex].classList.add('active');
    }, 4000);
  </script>

</body>
</html>