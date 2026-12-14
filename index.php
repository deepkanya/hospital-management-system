<?php
ini_set('session.gc_maxlifetime', 7200);
session_start();
require_once 'config/db.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_input = trim($_POST['login_input']);
    $password    = $_POST['password'];

    if (empty($login_input) || empty($password)) {
        $error_message = "Please fill in all fields.";
    } else {
        // Query to check matching username OR email
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $login_input, $login_input);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Check hashed password OR fallback plain-text password comparison
            if (password_verify($password, $user['password']) || $password === $user['password']) {
                $_SESSION['user_id']  = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role']     = $user['role'];

                // Redirect based on role
                if ($user['role'] === 'patient') {
                    header("Location: patient-dashboard.php");
                } elseif ($user['role'] === 'doctor') {
                    header("Location: doctor-dashboard.php");
                } elseif ($user['role'] === 'admin') {
                    header("Location: admin-dashboard.php");
                } else {
                    header("Location: patient-dashboard.php");
                }
                exit();
            } else {
                $error_message = "Incorrect password. Please try again.";
            }
        } else {
            $error_message = "No account found with that Username or Email.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Ruby Hall Clinic</title>
  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    .hero-container {
      position: relative;
      width: 100vw;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: flex-start;
      padding: 2rem 0 2rem 6%;
      overflow: hidden;
      background: #0f172a;
    }

    /* CSS Smooth Loop Carousel */
    .bg-slide {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background-size: cover;
      background-position: center;
      opacity: 0;
      animation: fadeCarousel 12s infinite ease-in-out;
      z-index: 1;
    }

    .slide-1 { background-image: url('images/img1.jpg'); animation-delay: 0s; }
    .slide-2 { background-image: url('images/img2.jpg'); animation-delay: 4s; }
    .slide-3 { background-image: url('images/img3.jpg'); animation-delay: 8s; }

    @keyframes fadeCarousel {
      0%   { opacity: 0; }
      10%  { opacity: 1; }
      33%  { opacity: 1; }
      43%  { opacity: 0; }
      100% { opacity: 0; }
    }

    .overlay {
      position: absolute;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: rgba(15, 23, 42, 0.45);
      z-index: 2;
    }

    .card-box {
      position: relative;
      z-index: 3;
      background: rgba(255, 255, 255, 0.96);
      backdrop-filter: blur(8px);
      padding: 2.2rem 2rem;
      border-radius: 16px;
      width: 100%;
      max-width: 400px;
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.35);
      border: 1px solid rgba(255, 255, 255, 0.5);
    }

    .brand-header {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 1.5rem;
    }

    .brand-logo { height: 44px; width: auto; }
    .brand-subtitle { font-size: 0.72rem; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
    .brand-title { font-size: 1.3rem; font-weight: 800; color: #0f172a; line-height: 1.1; }

    .alert-error {
      background-color: #fee2e2;
      border: 1px solid #f87171;
      color: #991b1b;
      padding: 10px 14px;
      border-radius: 8px;
      font-size: 0.88rem;
      margin-bottom: 1.25rem;
    }

    .form-group { margin-bottom: 1.1rem; }
    .form-group label {
      display: block;
      font-size: 0.85rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 5px;
    }

    .form-group input {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      font-size: 0.92rem;
      outline: none;
      background-color: #f8fafc;
      color: #0f172a;
      transition: all 0.2s;
    }

    /* Fix autofill blue styling */
    .form-group input:-webkit-autofill,
    .form-group input:-webkit-autofill:hover, 
    .form-group input:-webkit-autofill:focus {
      -webkit-text-fill-color: #0f172a;
      -webkit-box-shadow: 0 0 0px 1000px #f8fafc inset;
      transition: background-color 5000s ease-in-out 0s;
    }

    .form-group input:focus {
      border-color: #0284c7;
      background-color: #ffffff;
    }

    .btn-submit {
      width: 100%;
      background: #0284c7;
      color: #ffffff;
      border: none;
      padding: 12px;
      border-radius: 8px;
      font-size: 1rem;
      font-weight: 700;
      cursor: pointer;
      margin-top: 0.5rem;
      transition: background 0.2s;
    }

    .btn-submit:hover { background: #0369a1; }

    .form-footer {
      margin-top: 1.25rem;
      text-align: center;
      font-size: 0.88rem;
      color: #64748b;
    }

    .form-footer a { color: #0284c7; text-decoration: none; font-weight: 600; }
  </style>
</head>
<body>

  <div class="hero-container">
    <div class="bg-slide slide-1"></div>
    <div class="bg-slide slide-2"></div>
    <div class="bg-slide slide-3"></div>

    <div class="overlay"></div>

    <div class="card-box">
      <div class="brand-header">
        <img src="images/ruby-hall-logo.png" alt="Ruby Hall Clinic Logo" class="brand-logo" onerror="this.style.display='none'">
        <div>
          <div class="brand-subtitle">Grant Medical Foundation</div>
          <div class="brand-title">Ruby Hall Clinic</div>
        </div>
      </div>

      <h3 style="margin-bottom: 1.25rem; color: #0f172a; font-size: 1.2rem;">Account Login</h3>

      <?php if (!empty($error_message)): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error_message); ?></div>
      <?php endif; ?>

     <form action="index.php" method="POST" autocomplete="off">
        <div class="form-group">
          <label for="login_input">Username or Email</label>
          <input type="text" id="login_input" name="login_input" placeholder="Enter Username or Email" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" placeholder="Enter Password" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn-submit">Sign In</button>
      </form>

      <div class="form-footer">
        Don't have an account? <a href="register.php">Register Here</a>
      </div>
    </div>
  </div>

</body>
</html>