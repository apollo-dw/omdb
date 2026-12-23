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


    $stmt = $conn->prepare("SELECT `IsDefault` FROM `chart_filters` WHERE `FilterID` = ? AND `UserID` = ?;");
    $stmt->bind_param("ii", $filterId, $userId);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if ($result && $result['IsDefault'] == 1) {
        $stmt = $conn->prepare("UPDATE `chart_filters` SET `IsDefault` = 0 WHERE `FilterID` = ? AND `UserID` = ?;");
        $stmt->bind_param("ii", $filterId, $userId);
        $stmt->execute();
        $stmt->close();
        exit();
    }

    $stmt = $conn->prepare("UPDATE `chart_filters` SET `IsDefault` = 0 WHERE `UserID` = ?;");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE `chart_filters` SET `IsDefault` = 1 WHERE `FilterID` = ? AND `UserID` = ?;");
    $stmt->bind_param("ii", $filterId, $userId);
    $stmt->execute();
    $stmt->close();
