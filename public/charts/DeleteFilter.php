<?php
    require_once __DIR__ . '/../../app/base.php';

    $filterId = $_POST['id'] ?? -1;
    if ($filterId == -1) {
        http_response_code(400);
        exit();
    }

    if ($loggedIn == false) {
        http_response_code(401);
        exit();
    }

    $stmt = $conn->prepare("DELETE FROM `chart_filters` WHERE FilterID = ? AND UserID = ?;");
    $stmt->bind_param("ii", $filterId, $userId);

    $stmt->execute();
    $stmt->close();
