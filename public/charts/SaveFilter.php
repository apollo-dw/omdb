<?php
    require_once __DIR__ . '/../../app/base.php';

    $filter = $_POST['filter'] ?? -1;
    $name = $_POST['name'] ?? "";
    if ($filter == -1 || strlen($name) < 3 || strlen($name) > 50 || strlen($filter) > 8000) {
        http_response_code(400);
        exit();
    }

    if ($loggedIn == false) {
        http_response_code(401);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO `chart_filters` (UserID, Filter, Name) VALUES (?, ?, ?);");
    $stmt->bind_param("iss", $userId, $filter, $name);

    $stmt->execute();
    $stmt->close();
