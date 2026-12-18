
<?php

require_once "config.php";

header("Content-Type: application/json");

$result = $conn->query(
    "SELECT * FROM events"
);

$events = [];

while ($row = $result->fetch_assoc()) {

    $events[] = $row;
}

/* Convert PHP array into JSON */

$json_data = json_encode(
    $events,
    JSON_PRETTY_PRINT
);

/* Convert JSON into PHP objects */

$decoded_data = json_decode($json_data);

/* Display JSON response */

echo json_encode(
    [
        "success" => true,
        "events" => $decoded_data
    ],
    JSON_PRETTY_PRINT
);
?>