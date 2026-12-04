<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hostel Booking System | USTED</title>

    <link rel="stylesheet" href="assets/css/style.css?v=1">
</head>

<body>

    <!-- NAVIGATION BAR -->
    <header class="home-header">

        <div class="home-nav-container">

            <a href="index.php" class="home-logo">
                HOSTEL<span>BOOK</span>
            </a>

            <nav class="home-nav">
                <a href="index.php">Home</a>
                <a href="student/hostels.php">Browse Hostels</a>
                <a href="#how-it-works">How It Works</a>
                <a href="#about">About</a>
                <a href="student/login.php" class="home-login-btn">
                    Login
                </a>
            </nav>

        </div>

    </header>


    <!-- HERO SECTION -->
    <section class="home-hero">

        <div class="home-hero-content">

            <p class="home-small-heading">
                USTED HOSTEL BOOKING SYSTEM
            </p>

            <h1>
                Find Your Perfect
                <span>Student Hostel</span>
            </h1>

            <p class="home-hero-text">
                Finding accommodation around campus doesn't have
                to be stressful. Explore available hostels, compare
                facilities and room options, and apply for your
                preferred accommodation conveniently.
            </p>

            <div class="home-hero-buttons">

                <a href="student/hostels.php" class="home-primary-btn">
                    Browse Hostels
                </a>

                <a href="student/register.php" class="home-secondary-btn">
                    Create Student Account
                </a>

            </div>

        </div>

    </section>


    <!-- HOW IT WORKS -->
    <section class="home-how" id="how-it-works">

        <div class="home-section-heading">

            <p>GET STARTED</p>

            <h2>How It Works</h2>

            <span>
                Finding and applying for accommodation is simple.
            </span>

        </div>


        <div class="home-steps">

            <div class="home-step-card">

                <div class="home-step-number">01</div>

                <h3>Explore Hostels</h3>

                <p>
                    Browse available hostels and review their
                    prices, facilities, rules and room options.
                </p>

            </div>


            <div class="home-step-card">

                <div class="home-step-number">02</div>

                <h3>Apply for a Room</h3>

                <p>
                    Create a student account, sign in and submit
                    an application for your preferred room.
                </p>

            </div>


            <div class="home-step-card">

                <div class="home-step-number">03</div>

                <h3>Confirm Your Booking</h3>

                <p>
                    Wait for the hostel administrator's decision.
                    If approved, visit the hostel for final review
                    and physical payment.
                </p>

            </div>

        </div>

    </section>


    <!-- FEATURES -->
    <section class="home-features" id="about">

        <div class="home-section-heading">

            <p>WHY USE OUR SYSTEM?</p>

            <h2>Accommodation Made Easier</h2>

            <span>
                Important information to help students make
                informed accommodation choices.
            </span>

        </div>


        <div class="home-feature-grid">

            <div class="home-feature-card">
                <h3>Hostel Information</h3>

                <p>
                    View hostel descriptions, rules, prices
                    and available facilities.
                </p>
            </div>


            <div class="home-feature-card">
                <h3>Room Availability</h3>

                <p>
                    Explore available room options before
                    submitting a booking application.
                </p>
            </div>


            <div class="home-feature-card">
                <h3>Booking Management</h3>

                <p>
                    Submit applications and keep track of
                    your booking status.
                </p>
            </div>


            <div class="home-feature-card">
                <h3>Convenient Communication</h3>

                <p>
                    Receive important booking updates
                    through email notifications.
                </p>
            </div>

        </div>

    </section>


    <!-- STUDENT CALL TO ACTION -->
    <section class="home-cta">

        <h2>Ready to Find Your Accommodation?</h2>

        <p>
            Explore available hostels and take the first step
            towards securing your student accommodation.
        </p>

        <a href="student/hostels.php" class="home-primary-btn">
            Explore Hostels
        </a>

    </section>


    <!-- FOOTER -->
    <footer class="home-footer">

        <div class="home-footer-content">

            <div>
                <h3>HOSTEL BOOKING SYSTEM</h3>

                <p>
                    A student accommodation platform for
                    USTED and its surrounding community.
                </p>
            </div>


            <div>
                <h3>Quick Links</h3>

                <a href="student/hostels.php">Browse Hostels</a>
                <a href="student/login.php">Student Login</a>
                <a href="student/register.php">Student Registration</a>
            </div>


            <div>
                <h3>Administrator Access</h3>

                <a href="hostel_admin/login.php">
                    Hostel Admin Login
                </a>

                <a href="hostel_admin/register.php">
                    Hostel Admin Registration
                </a>

                <a href="super_admin/login.php">
                    Super Admin Login
                </a>
            </div>

        </div>


        <div class="home-footer-bottom">

            <p>
                &copy; <?php echo date("Y"); ?>
                USTED Hostel Booking System. All Rights Reserved.
            </p>

        </div>

    </footer>

</body>
</html>