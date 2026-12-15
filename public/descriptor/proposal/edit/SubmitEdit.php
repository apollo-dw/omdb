<?php
    ob_start();
    require_once __DIR__ . '/../../../../app/base.php';

    if (!$loggedIn) {
        http_response_code(401);
        exit();
    }

    $proposalID = $_POST['ProposalID'];
    $descriptorName = $_POST["DescriptorName"];
    $shortDescription = $_POST["ShortDescription"];
    $longDescription = $_POST["LongDescription"];
    $parentID = $_POST["ParentDescriptorID"];
    $usable = $_POST["Usable"];
    $mode = $_POST["Mode"];

    $stmt = $conn->prepare("SELECT * FROM `descriptor_proposals` WHERE ProposalID = ?;");
    $stmt->bind_param("i", $proposalID);
    $stmt->execute();
    $proposal = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($parentID === "") {
        $parentID = null;
    }

    $stmt = $conn->prepare("UPDATE `descriptor_proposals` SET Name = ?, ShortDescription = ?, LongDescription = ?, ParentID = ?, Usable = ?, Mode = ? WHERE ProposerID = ? AND ProposalID = ?;");
    $stmt->bind_param("ssssiiii", $descriptorName, $shortDescription, $longDescription, $parentID, $usable, $mode, $userId, $proposalID);
    $stmt->execute();
    $stmt->close();

    header('Location: ../?id=' . $proposalID);
