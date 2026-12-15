<?php
    require_once __DIR__ . '/../../../app/base.php';

    if (!$loggedIn) {
        http_response_code(401);
        exit();
    }

    if ($userName != "moonpoint") {
        http_response_code(403);
        exit();
    }

    header('Content-Type: application/json');

    $proposalID = (int)($_POST["proposalID"] ?? 0);
    $newStatus = $_POST["newStatus"] ?? '';

    if ($proposalID <= 0 || !in_array($newStatus, ['pending', 'approved', 'denied'], true)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid request parameters']);
        exit();
    }

    try {
        $conn->begin_transaction();

        if ($newStatus === "approved") {
            $stmt = $conn->prepare("
                SELECT DescriptorID, Name, ShortDescription, LongDescription, ParentID, Usable, Mode, Type
                FROM descriptor_proposals
                WHERE ProposalID = ?
                LIMIT 1
            ");
            $stmt->bind_param("i", $proposalID);
            $stmt->execute();
            $proposal = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$proposal) {
                $conn->rollback();
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Proposal not found']);
                exit();
            }

            $type = $proposal['Type'] ?? 'modify';
            $descriptorID = $proposal['DescriptorID'] !== null ? (int)$proposal['DescriptorID'] : null;
            $parentID = $proposal['ParentID'] !== null ? (int)$proposal['ParentID'] : null;
            $usable = (int)$proposal['Usable'];
            $mode = $proposal['Mode'] !== null ? (int)$proposal['Mode'] : null;

            if ($type === 'new') {
                $insertStmt = $conn->prepare("
                    INSERT INTO descriptors (Name, ShortDescription, LongDescription, ParentID, Usable, Mode)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->bind_param(
                    "sssiii",
                    $proposal['Name'],
                    $proposal['ShortDescription'],
                    $proposal['LongDescription'],
                    $parentID,
                    $usable,
                    $mode
                );
                $insertStmt->execute();
                $descriptorID = $conn->insert_id;
                $insertStmt->close();

                $linkStmt = $conn->prepare("UPDATE descriptor_proposals SET DescriptorID = ? WHERE ProposalID = ?");
                $linkStmt->bind_param("ii", $descriptorID, $proposalID);
                $linkStmt->execute();
                $linkStmt->close();
            } elseif ($type === 'delete' && $descriptorID !== null) {
                $delStmt = $conn->prepare("DELETE FROM descriptors WHERE DescriptorID = ?");
                $delStmt->bind_param("i", $descriptorID);
                $delStmt->execute();
                $delStmt->close();
            } elseif ($descriptorID !== null) {
                $descStmt = $conn->prepare("
                    UPDATE descriptors
                    SET Name = ?, ShortDescription = ?, LongDescription = ?, ParentID = ?, Usable = ?, Mode = ?
                    WHERE DescriptorID = ?
                ");
                $descStmt->bind_param(
                    "sssiiii",
                    $proposal['Name'],
                    $proposal['ShortDescription'],
                    $proposal['LongDescription'],
                    $parentID,
                    $usable,
                    $mode,
                    $descriptorID
                );
                $descStmt->execute();
                $descStmt->close();
            }
        }

        $updateStmt = $conn->prepare("UPDATE descriptor_proposals SET `Status` = ?, `EditorID` = ? WHERE `ProposalID` = ?");
        $updateStmt->bind_param("sii", $newStatus, $userId, $proposalID);
        $updateStmt->execute();
        $updateStmt->close();

        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Status submitted successfully'
        ]);
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }
