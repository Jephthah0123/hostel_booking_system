<?php

require_once "../config/database.php";

// Retrieve approved hostels, their rooms and room occupancy
$sql = "SELECT
            h.hostel_id,
            h.hostel_name,
            h.location,
            h.contact_number,
            h.description,
            h.hostel_rules,

            r.room_id,
            r.room_number,
            r.room_type,
            r.price,
            r.capacity,
            r.availability_status,

            COUNT(
                CASE
                    WHEN b.booking_status IN ('approved', 'confirmed')
                    THEN 1
                END
            ) AS occupied_spaces

        FROM hostels h

        LEFT JOIN rooms r
            ON h.hostel_id = r.hostel_id

        LEFT JOIN booking_applications b
            ON r.room_id = b.room_id

        WHERE h.hostel_status = 'approved'

        GROUP BY
            h.hostel_id,
            h.hostel_name,
            h.location,
            h.contact_number,
            h.description,
            h.hostel_rules,
            r.room_id,
            r.room_number,
            r.room_type,
            r.price,
            r.capacity,
            r.availability_status

        ORDER BY h.hostel_name, r.room_number";

$stmt = $conn->prepare($sql);
$stmt->execute();

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Organise rooms under their respective hostels
$hostels = [];

foreach ($results as $row) {

    $hostel_id = $row["hostel_id"];

    if (!isset($hostels[$hostel_id])) {

        $hostels[$hostel_id] = [
            "hostel_name" => $row["hostel_name"],
            "location" => $row["location"],
            "contact_number" => $row["contact_number"],
            "description" => $row["description"],
            "hostel_rules" => $row["hostel_rules"],
            "rooms" => [],
            "images" => []
        ];

    }

    if ($row["room_id"] !== null) {

        $capacity = (int)$row["capacity"];

        $occupied = (int)$row["occupied_spaces"];

        $available = max(0, $capacity - $occupied);

        $hostels[$hostel_id]["rooms"][] = [

            "room_id" => $row["room_id"],
            "room_number" => $row["room_number"],
            "room_type" => $row["room_type"],
            "price" => $row["price"],
            "capacity" => $capacity,
            "occupied" => $occupied,
            "available" => $available,
            "availability_status" => $row["availability_status"]

        ];

    }

}


// Retrieve photos belonging to approved hostels
$image_sql = "SELECT
                  hi.hostel_id,
                  hi.image_path,
                  hi.image_category,
                  hi.image_caption,
                  hi.is_primary

              FROM hostel_images hi

              INNER JOIN hostels h
                  ON hi.hostel_id = h.hostel_id

              WHERE h.hostel_status = 'approved'

              ORDER BY hi.is_primary DESC, hi.uploaded_at DESC";

$image_stmt = $conn->prepare($image_sql);
$image_stmt->execute();

$images = $image_stmt->fetchAll(PDO::FETCH_ASSOC);


// Organise photos under their respective hostels
foreach ($images as $image) {

    $hostel_id = $image["hostel_id"];

    if (isset($hostels[$hostel_id])) {

        $hostels[$hostel_id]["images"][] = $image;

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Browse Hostels | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .hostel-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin: 15px 0 25px;
        }

        .hostel-gallery-item {
            margin: 0;
        }

        .hostel-gallery-item img {
            width: 100%;
            height: 170px;
            object-fit: cover;
            border-radius: 8px;
            display: block;
        }

        .hostel-gallery-item figcaption {
            font-size: 13px;
            margin-top: 5px;
            color: #555;
        }

        .hostel-rules {
            background: #f5f6f8;
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .hostel-rules h3 {
            margin-top: 0;
        }

        .room-item {
            margin-bottom: 15px;
        }

        .image-category {
            text-transform: capitalize;
        }

        @media (max-width: 480px) {

            .hostel-gallery {
                grid-template-columns: 1fr 1fr;
            }

            .hostel-gallery-item img {
                height: 130px;
            }

        }

    </style>

</head>

<body>

    <header class="main-header">

        <div class="header-content">

            <h2>Hostel Booking System</h2>

            <nav>

                <a href="hostels.php">Browse Hostels</a>

                <a href="login.php">Student Login</a>

                <a href="register.php" class="nav-button">Register</a>

            </nav>

        </div>

    </header>


    <main class="hostels-container">

        <div class="page-heading">

            <h1>Find Your Hostel</h1>

            <p>
                Explore approved hostels, view their facilities and rules,
                and check available spaces in each room.
            </p>

        </div>


        <?php if (count($hostels) > 0): ?>

            <div class="hostel-grid">

                <?php foreach ($hostels as $hostel_id => $hostel): ?>

                    <div class="hostel-card">

                        <h2>
                            <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
                        </h2>


                        <!-- Hostel Photos -->

                        <h3>Hostel Photos</h3>

                        <?php if (count($hostel["images"]) > 0): ?>

                            <div class="hostel-gallery">

                                <?php foreach ($hostel["images"] as $image): ?>

                                    <?php
                                        $image_file = basename($image["image_path"]);

                                        $image_url = "../assets/uploads/hostel_images/"
                                                    . rawurlencode($image_file);

                                        $image_alt = !empty($image["image_caption"])
                                                    ? $image["image_caption"]
                                                    : $hostel["hostel_name"] . " photo";
                                    ?>

                                    <figure class="hostel-gallery-item">

                                        <img
                                            src="<?php echo htmlspecialchars($image_url); ?>"
                                            alt="<?php echo htmlspecialchars($image_alt); ?>"
                                            loading="lazy"
                                        >

                                        <figcaption>

                                            <span class="image-category">
                                                <?php echo htmlspecialchars(
                                                    $image["image_category"]
                                                ); ?>
                                            </span>

                                            <?php if (!empty($image["image_caption"])): ?>

                                                - <?php echo htmlspecialchars(
                                                    $image["image_caption"]
                                                ); ?>

                                            <?php endif; ?>

                                        </figcaption>

                                    </figure>

                                <?php endforeach; ?>

                            </div>

                        <?php else: ?>

                            <p>No hostel photos have been uploaded yet.</p>

                        <?php endif; ?>


                        <!-- Hostel Information -->

                        <h3>Hostel Information</h3>

                        <p>

                            <strong>Location:</strong>

                            <?php echo htmlspecialchars($hostel["location"]); ?>

                        </p>


                        <p>

                            <strong>Contact:</strong>

                            <?php echo htmlspecialchars(
                                $hostel["contact_number"] ?? "Not provided"
                            ); ?>

                        </p>


                        <p class="hostel-description">

                            <?php echo nl2br(htmlspecialchars(
                                $hostel["description"] ?? "No description available."
                            )); ?>

                        </p>


                        <!-- Hostel Rules -->

                        <div class="hostel-rules">

                            <h3>Hostel Rules</h3>

                            <?php if (!empty($hostel["hostel_rules"])): ?>

                                <p>
                                    <?php echo nl2br(htmlspecialchars(
                                        $hostel["hostel_rules"]
                                    )); ?>
                                </p>

                            <?php else: ?>

                                <p>No hostel rules have been provided.</p>

                            <?php endif; ?>

                        </div>


                        <!-- Available Rooms -->

                        <h3>Available Rooms</h3>


                        <?php if (count($hostel["rooms"]) > 0): ?>

                            <?php foreach ($hostel["rooms"] as $room): ?>

                                <div class="room-item">

                                    <p>
                                        <strong>Room:</strong>

                                        <?php echo htmlspecialchars($room["room_number"]); ?>
                                    </p>


                                    <p>
                                        <strong>Type:</strong>

                                        <?php echo htmlspecialchars($room["room_type"]); ?>
                                    </p>


                                    <p>
                                        <strong>Price:</strong>

                                        GH₵<?php echo number_format(
                                            (float)$room["price"],
                                            2
                                        ); ?>
                                    </p>


                                    <p>
                                        <strong>Total Capacity:</strong>

                                        <?php echo $room["capacity"]; ?> students
                                    </p>


                                    <p>
                                        <strong>Occupied Spaces:</strong>

                                        <?php echo $room["occupied"]; ?>
                                    </p>


                                    <p>
                                        <strong>Available Spaces:</strong>

                                        <?php echo $room["available"]; ?>
                                    </p>


                                    <?php if ($room["availability_status"] !== "available"): ?>

                                        <p class="pending-message">
                                            This room is currently unavailable.
                                        </p>


                                    <?php elseif ($room["available"] <= 0): ?>

                                        <p class="pending-message">
                                            This room is fully occupied.
                                        </p>


                                    <?php else: ?>

                                        <a
                                            href="login.php?room_id=<?php echo (int)$room["room_id"]; ?>"
                                            class="apply-btn"
                                        >
                                            Apply for One Space
                                        </a>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>


                        <?php else: ?>

                            <p class="no-rooms">
                                No rooms have been added to this hostel yet.
                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>


        <?php else: ?>

            <div class="empty-message">

                <h2>No Approved Hostels Yet</h2>

                <p>
                    Approved hostels will appear here when they become available.
                </p>

            </div>

        <?php endif; ?>

    </main>

</body>

</html>