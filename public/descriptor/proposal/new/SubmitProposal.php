<?php
    ob_start();
    require_once __DIR__ . '/../../../../app/base.php';

    if (!$loggedIn) {
        http_response_code(401);
        exit();
    }

    $descriptorName = $_POST["DescriptorName"];
    $shortDescription = $_POST["ShortDescription"];
    $longDescription = $_POST["LongDescription"];
    $parentID = $_POST["ParentDescriptorID"];
    $usable = $_POST["Usable"];
    $mode = $_POST["Mode"];
    $entryComment = trim($_POST["EntryComment"] ?? "");

    $descriptorIdTarget = isset($_POST["DescriptorID"]) && $_POST["DescriptorID"] !== "" ? intval($_POST["DescriptorID"]) : null;
    $type = !is_null($descriptorIdTarget) ? "modify" : "new";

    if (strlen($entryComment ?? "") < 3) {
        http_response_code(400);
        exit();
    }

    if ($parentID === "") {
        $parentID = null;
    }

    $stmt = $conn->prepare("INSERT INTO `descriptor_proposals` (DescriptorID, Name, ShortDescription, LongDescription, ParentID, Usable, Mode, Type, ProposerID) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);");
    $stmt->bind_param("isssiiisi", $descriptorIdTarget, $descriptorName, $shortDescription, $longDescription, $parentID, $usable, $mode, $type, $userId);
    $stmt->execute();
    $proposalId = $stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO `descriptor_proposal_comments` (UserID, ProposalID, Comment) VALUES (?, ?, ?);");
    $stmt->bind_param("iis", $userId, $proposalId, $entryComment);
    $stmt->execute();
    $stmt->close();

    header('Location: ../?id=' . $proposalId);
