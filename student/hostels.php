<?php

require_once "../config/database.php";

// Retrieve approved hostels, their rooms and room occupancy
$sql = "SELECT
            h.hostel_id,
            h.hostel_name,
            h.location,
            h.contact_number,
            h.description,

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
            "rooms" => []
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

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Browse Hostels | Hostel Booking System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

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
                Explore approved hostels and check available spaces in each room.
            </p>

        </div>


        <?php if (count($hostels) > 0): ?>

            <div class="hostel-grid">

                <?php foreach ($hostels as $hostel_id => $hostel): ?>

                    <div class="hostel-card">

                        <h2>
                            <?php echo htmlspecialchars($hostel["hostel_name"]); ?>
                        </h2>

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

                            <?php echo htmlspecialchars(
                                $hostel["description"] ?? "No description available."
                            ); ?>

                        </p>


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