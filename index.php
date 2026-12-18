
<?php

require_once "functions.php";

$page = $_GET["page"] ?? "home";

$message = "";
$error = "";

/* PROCESS FORM SUBMISSIONS */

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    verify_csrf();

    $action = $_POST["action"] ?? "";

    /* USER REGISTRATION */

    if ($action == "register") {

        $name = trim($_POST["full_name"]);
        $email = strtolower(trim($_POST["email"]));
        $mobile = trim($_POST["mobile"]);
        $password = $_POST["password"];
        $confirm = $_POST["confirm_password"];

        if (
            empty($name) ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^[0-9+\-\s]{10,20}$/', $mobile) ||
            strlen($password) < 8 ||
            $password != $confirm
        ) {

            $error = "Please enter valid details.";
            $page = "register";

        } else {

            $hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare(
                "INSERT INTO users
                (full_name,email,mobile,password_hash)
                VALUES (?,?,?,?)"
            );

            $stmt->bind_param(
                "ssss",
                $name,
                $email,
                $mobile,
                $hash
            );

            if ($stmt->execute()) {

                $message = "Registration Successful!";
                $page = "login";

            } else {

                $error = "Email already registered.";
                $page = "register";
            }

            $stmt->close();
        }
    }

    /* USER LOGIN */

    if ($action == "login") {

        $email = strtolower(trim($_POST["email"]));
        $password = $_POST["password"];

        $stmt = $conn->prepare(
            "SELECT * FROM users WHERE email=?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $user = $stmt->get_result()->fetch_assoc();

        if (
            $user &&
            password_verify(
                $password,
                $user["password_hash"]
            )
        ) {

            session_regenerate_id(true);

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["user_name"] = $user["full_name"];

            header("Location: index.php?page=dashboard");
            exit;

        } else {

            $error = "Invalid Email or Password!";
            $page = "login";
        }

        $stmt->close();
    }

    /* BOOK TICKETS */

    if ($action == "book") {

        require_login();

        $event_id = filter_input(
            INPUT_POST,
            "event_id",
            FILTER_VALIDATE_INT
        );

        $tickets = filter_input(
            INPUT_POST,
            "tickets",
            FILTER_VALIDATE_INT
        );

        if (!$event_id || !$tickets || $tickets < 1 || $tickets > 10) {

            $error = "Invalid ticket quantity.";

        } else {

            try {

                $conn->begin_transaction();

                $stmt = $conn->prepare(
                    "SELECT ticket_price,available_seats
                    FROM events WHERE id=? FOR UPDATE"
                );

                $stmt->bind_param("i", $event_id);
                $stmt->execute();

                $event = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (
                    !$event ||
                    $event["available_seats"] < $tickets
                ) {
                    throw new Exception(
                        "Not enough seats available!"
                    );
                }

                $total = $event["ticket_price"] * $tickets;

                $booking_code =
                    "BK" . strtoupper(bin2hex(random_bytes(5)));

                $uid = $_SESSION["user_id"];

                $stmt = $conn->prepare(
                    "INSERT INTO bookings
                    (booking_code,user_id,event_id,tickets,total_amount)
                    VALUES (?,?,?,?,?)"
                );

                $stmt->bind_param(
                    "siiid",
                    $booking_code,
                    $uid,
                    $event_id,
                    $tickets,
                    $total
                );

                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare(
                    "UPDATE events
                    SET available_seats = available_seats - ?
                    WHERE id=?"
                );

                $stmt->bind_param(
                    "ii",
                    $tickets,
                    $event_id
                );

                $stmt->execute();
                $stmt->close();

                $conn->commit();

                $message =
                    "Booking Confirmed! Booking ID: " .
                    $booking_code;

            } catch (Throwable $ex) {

                $conn->rollback();
                $error = $ex->getMessage();
            }
        }

        $page = "bookings";
    }

    /* UPDATE BOOKING */

    if ($action == "update_booking") {

        require_login();

        $id = (int)$_POST["booking_id"];
        $new_tickets = (int)$_POST["tickets"];
        $uid = (int)$_SESSION["user_id"];

        try {

            if ($new_tickets < 1 || $new_tickets > 10) {
                throw new Exception("Invalid ticket quantity.");
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT b.event_id,b.tickets,e.ticket_price
                FROM bookings b
                JOIN events e ON b.event_id=e.id
                WHERE b.id=? AND b.user_id=?
                AND b.status='Confirmed' FOR UPDATE"
            );

            $stmt->bind_param("ii", $id, $uid);
            $stmt->execute();

            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$booking) {
                throw new Exception("Booking not found.");
            }

            $difference =
                $new_tickets - $booking["tickets"];

            if ($difference > 0) {

                $stmt = $conn->prepare(
                    "SELECT available_seats
                    FROM events WHERE id=? FOR UPDATE"
                );

                $stmt->bind_param("i", $booking["event_id"]);
                $stmt->execute();

                $seats = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($seats["available_seats"] < $difference) {
                    throw new Exception("Not enough seats!");
                }

                $stmt = $conn->prepare(
                    "UPDATE events
                    SET available_seats=available_seats-?
                    WHERE id=?"
                );

            } elseif ($difference < 0) {

                $difference = abs($difference);

                $stmt = $conn->prepare(
                    "UPDATE events
                    SET available_seats=available_seats+?
                    WHERE id=?"
                );
            }

            if ($difference != 0) {

                $stmt->bind_param(
                    "ii",
                    $difference,
                    $booking["event_id"]
                );

                $stmt->execute();
                $stmt->close();
            }

            $amount =
                $booking["ticket_price"] * $new_tickets;

            $stmt = $conn->prepare(
                "UPDATE bookings
                SET tickets=?,total_amount=?
                WHERE id=? AND user_id=?"
            );

            $stmt->bind_param(
                "idii",
                $new_tickets,
                $amount,
                $id,
                $uid
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $message = "Booking Updated Successfully!";

        } catch (Throwable $ex) {

            $conn->rollback();
            $error = $ex->getMessage();
        }

        $page = "bookings";
    }

    /* CANCEL BOOKING */

    if ($action == "cancel_booking") {

        require_login();

        $id = (int)$_POST["booking_id"];
        $uid = (int)$_SESSION["user_id"];

        try {

            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT event_id,tickets
                FROM bookings
                WHERE id=? AND user_id=?
                AND status='Confirmed' FOR UPDATE"
            );

            $stmt->bind_param("ii", $id, $uid);
            $stmt->execute();

            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$booking) {
                throw new Exception("Booking not found.");
            }

            $stmt = $conn->prepare(
                "UPDATE bookings
                SET status='Cancelled'
                WHERE id=? AND user_id=?"
            );

            $stmt->bind_param("ii", $id, $uid);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare(
                "UPDATE events
                SET available_seats=available_seats+?
                WHERE id=?"
            );

            $stmt->bind_param(
                "ii",
                $booking["tickets"],
                $booking["event_id"]
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $message = "Booking Cancelled Successfully!";

        } catch (Throwable $ex) {

            $conn->rollback();
            $error = $ex->getMessage();
        }

        $page = "bookings";
    }
}

/* LOGOUT */

if ($page == "logout") {

    $_SESSION = [];

    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: index.php?page=login");
    exit;
}

/* PROTECT PRIVATE PAGES */

if (
    in_array(
        $page,
        ["dashboard", "bookings"],
        true
    )
) {
    require_login();
}

/* HEADER */

function header_html() {

    echo '
    <!DOCTYPE html>
    <html>
    <head>
        <title>Online Event Booking System</title>
        <link rel="stylesheet" href="style.css">
        <meta name="viewport" content="width=device-width, initial-scale=1">
    </head>

    <body>

    <header>
        <h2>EventEase</h2>

        <nav>
            <a href="index.php">Home</a>
            <a href="index.php?page=events">Events</a>';

    if (isset($_SESSION["user_id"])) {

        echo '
            <a href="index.php?page=dashboard">Dashboard</a>
            <a href="index.php?page=bookings">My Bookings</a>
            <a href="index.php?page=logout">Logout</a>';

    } else {

        echo '
            <a href="index.php?page=register">Register</a>
            <a href="index.php?page=login">Login</a>';
    }

    echo '
        </nav>
    </header>

    <main>';
}

function footer_html() {

    echo '
    </main>

    <footer>
        Online Event Booking System
    </footer>

    </body>
    </html>';
}

header_html();

if ($message) {
    echo "<p class='success'>" . e($message) . "</p>";
}

if ($error) {
    echo "<p class='error'>" . e($error) . "</p>";
}

/* HOME PAGE */

if ($page == "home") {

    echo '
    <section class="hero">
        <h1>Welcome to EventEase</h1>

        <p>Discover and book your favourite events.</p>

        <a class="button"
        href="index.php?page=events">
        Explore Events
        </a>
    </section>';
}

/* REGISTRATION PAGE */

elseif ($page == "register") {

    echo '
    <section class="panel">

        <h1>User Registration</h1>

        <form method="POST">

            <input type="hidden"
            name="csrf_token"
            value="'.e(csrf_token()).'">

            <input type="hidden"
            name="action"
            value="register">

            <label>Full Name</label>
            <input type="text" name="full_name" required>

            <label>Email Address</label>
            <input type="email" name="email" required>

            <label>Mobile Number</label>
            <input type="text" name="mobile" required>

            <label>Password</label>
            <input type="password"
            name="password" minlength="8" required>

            <label>Confirm Password</label>
            <input type="password"
            name="confirm_password" required>

            <button type="submit">Register</button>

        </form>

    </section>';
}

/* LOGIN PAGE */

elseif ($page == "login") {

    echo '
    <section class="panel">

        <h1>User Login</h1>

        <form method="POST">

            <input type="hidden"
            name="csrf_token"
            value="'.e(csrf_token()).'">

            <input type="hidden"
            name="action"
            value="login">

            <label>Email Address</label>
            <input type="email" name="email" required>

            <label>Password</label>
            <input type="password" name="password" required>

            <button type="submit">Login</button>

        </form>

    </section>';
}

/* DASHBOARD */

elseif ($page == "dashboard") {

    echo '
    <section class="panel">

        <h1>Welcome, '
        .e($_SESSION["user_name"]).
        '</h1>

        <p>Welcome to your event booking dashboard.</p>

        <a class="button"
        href="index.php?page=events">
        Browse Events
        </a>

        <a class="button"
        href="index.php?page=bookings">
        My Bookings
        </a>

    </section>';
}

/* AVAILABLE EVENTS AND EVENT DETAILS */

elseif ($page == "events" || $page == "event") {

    $id = (int)($_GET["id"] ?? 0);

    if ($page == "event" && $id) {

        $stmt = $conn->prepare(
            "SELECT * FROM events WHERE id=?"
        );

        $stmt->bind_param("i", $id);
        $stmt->execute();

        $event = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($event) {

            echo '
            <section class="panel">

                <h1>'.e($event["event_name"]).'</h1>

                <p>Event ID: '.e($event["id"]).'</p>

                <p>Category: '.e($event["category"]).'</p>

                <p>Date: '.e($event["event_date"]).'</p>

                <p>Time: '.e($event["event_time"]).'</p>

                <p>Venue: '.e($event["venue"]).'</p>

                <p>Ticket Price: ₹'.e($event["ticket_price"]).'</p>

                <p>Available Seats: '.e($event["available_seats"]).'</p>';

            if (isset($_SESSION["user_id"])) {

                echo '
                <form method="POST">

                    <input type="hidden"
                    name="csrf_token"
                    value="'.e(csrf_token()).'">

                    <input type="hidden"
                    name="action"
                    value="book">

                    <input type="hidden"
                    name="event_id"
                    value="'.e($event["id"]).'">

                    <label>Number of Tickets</label>

                    <input type="number"
                    name="tickets"
                    min="1" max="10" required>

                    <button type="submit">
                    Book Tickets
                    </button>

                </form>';

            } else {

                echo '<p>Please login to book tickets.</p>';
            }

            echo '</section>';

        } else {

            echo "<p>Event not found.</p>";
        }

    } else {

        $result = $conn->query(
            "SELECT * FROM events ORDER BY event_date"
        );

        echo "<h1>Available Events</h1>";

        echo "<div class='cards'>";

        while ($event = $result->fetch_assoc()) {

            echo '
            <div class="card">

                <h2>'.e($event["event_name"]).'</h2>

                <p>Category: '.e($event["category"]).'</p>

                <p>Date: '.e($event["event_date"]).'</p>

                <p>Time: '.e($event["event_time"]).'</p>

                <p>Venue: '.e($event["venue"]).'</p>

                <p>Price: ₹'.e($event["ticket_price"]).'</p>

                <p>Seats: '.e($event["available_seats"]).'</p>

                <a class="button"
                href="index.php?page=event&id='
                .e($event["id"]).'">
                View Details
                </a>

            </div>';
        }

        echo "</div>";
    }
}

/* MY BOOKINGS */

elseif ($page == "bookings") {

    $uid = (int)$_SESSION["user_id"];

    $stmt = $conn->prepare(
        "SELECT b.*,e.event_name,e.event_date
        FROM bookings b
        JOIN events e ON b.event_id=e.id
        WHERE b.user_id=?
        ORDER BY b.booked_at DESC"
    );

    $stmt->bind_param("i", $uid);
    $stmt->execute();

    $result = $stmt->get_result();

    echo '
    <h1>My Bookings</h1>

    <div class="table-wrap">

    <table>

    <tr>
        <th>Booking ID</th>
        <th>Event</th>
        <th>Date</th>
        <th>Tickets</th>
        <th>Total Amount</th>
        <th>Status</th>
        <th>Action</th>
    </tr>';

    while ($booking = $result->fetch_assoc()) {

        echo '
        <tr>

            <td>'.e($booking["booking_code"]).'</td>

            <td>'.e($booking["event_name"]).'</td>

            <td>'.e($booking["event_date"]).'</td>

            <td>'.e($booking["tickets"]).'</td>

            <td>₹'.e($booking["total_amount"]).'</td>

            <td>'.e($booking["status"]).'</td>

            <td>';

        if ($booking["status"] == "Confirmed") {

            echo '
            <form method="POST" class="inline">

                <input type="hidden"
                name="csrf_token"
                value="'.e(csrf_token()).'">

                <input type="hidden"
                name="action"
                value="update_booking">

                <input type="hidden"
                name="booking_id"
                value="'.e($booking["id"]).'">

                <input type="number"
                name="tickets"
                min="1" max="10"
                value="'.e($booking["tickets"]).'"
                required>

                <button>Update</button>

            </form>

            <form method="POST" class="inline"
            onsubmit="return confirm(\'Cancel booking?\')">

                <input type="hidden"
                name="csrf_token"
                value="'.e(csrf_token()).'">

                <input type="hidden"
                name="action"
                value="cancel_booking">

                <input type="hidden"
                name="booking_id"
                value="'.e($booking["id"]).'">

                <button class="danger">Cancel</button>

            </form>';
        }

        echo '
            </td>

        </tr>';
    }

    echo '
    </table>
    </div>';

    $stmt->close();
}

else {

    echo "<h1>Page Not Found</h1>";
}

footer_html();

?>
