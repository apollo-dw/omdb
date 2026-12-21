<?php
    require_once __DIR__ . '/../../../app/base.php';

    if (!$loggedIn) {
        http_response_code(401);
        exit();
    }

    header('Content-Type: application/json');

    $setID = $_POST["setID"];
    $descriptorID = $_POST["descriptorID"];

    if (!isset($_POST["vote"]) || !in_array((int)$_POST["vote"], array(0, 1), true)) {
        http_response_code(400);
        exit();
    }

    $vote = (int)$_POST["vote"];

    $stmt = $conn->prepare("SELECT SetID FROM beatmapsets WHERE SetID = ?;");
    $stmt->bind_param('i', $setID);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 0) {
        http_response_code(404);
        exit();
    }

    $stmt = $conn->prepare("SELECT * FROM descriptors WHERE DescriptorID = ?;");
    $stmt->bind_param('i', $descriptorID);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 0) {
        http_response_code(404);
        exit();
    }

    $descriptor = $result->fetch_assoc();

    $stmt = $conn->prepare("SELECT BeatmapID, Mode FROM beatmaps WHERE SetID = ?;");
    $stmt->bind_param('i', $setID);
    $stmt->execute();
    $result = $stmt->get_result();

    $beatmaps = array();
    while ($row = $result->fetch_assoc()) {
        if ($descriptor['Mode'] === null || $descriptor['Mode'] === $row['Mode']) {
            $beatmaps[] = (int)$row['BeatmapID'];
        }
    }

    if (empty($beatmaps)) {
        http_response_code(400);
        exit();
    }

    $allVotesMatch = true;
    $hasVotes = false;

    foreach ($beatmaps as $beatmapID) {
        $checkVoteStmt = $conn->prepare("SELECT VoteID, Vote FROM descriptor_votes WHERE BeatmapID = ? AND UserID = ? AND DescriptorID = ?");
        $checkVoteStmt->bind_param("iii", $beatmapID, $userId, $descriptorID);
        $checkVoteStmt->execute();
        $checkVoteResult = $checkVoteStmt->get_result();

        if ($checkVoteResult->num_rows === 0) {
            $allVotesMatch = false;
        } else {
            $voteIDRow = $checkVoteResult->fetch_assoc();
            $hasVotes = true;

            if ($voteIDRow["Vote"] != $vote) {
                $allVotesMatch = false;
            }
        }
    }

    $removeVotes = $hasVotes && $allVotesMatch;

    foreach ($beatmaps as $beatmapID) {
        $checkVoteStmt = $conn->prepare("SELECT VoteID, Vote FROM descriptor_votes WHERE BeatmapID = ? AND UserID = ? AND DescriptorID = ?");
        $checkVoteStmt->bind_param("iii", $beatmapID, $userId, $descriptorID);
        $checkVoteStmt->execute();
        $checkVoteResult = $checkVoteStmt->get_result();

        if ($removeVotes) {
            if ($checkVoteResult->num_rows > 0) {
                $voteIDRow = $checkVoteResult->fetch_assoc();
                $voteID = $voteIDRow["VoteID"];

                $removeStmt = $conn->prepare("DELETE FROM descriptor_votes WHERE VoteID = ?");
                $removeStmt->bind_param("i", $voteID);
                $removeStmt->execute();
            }
        } else {
            if ($checkVoteResult->num_rows === 0) {
                $insertStmt = $conn->prepare("INSERT INTO descriptor_votes (BeatmapID, UserID, Vote, DescriptorID) VALUES (?, ?, ?, ?)");
                $insertStmt->bind_param("iiii", $beatmapID, $userId, $vote, $descriptorID);
                $insertStmt->execute();
            } else {
                $voteIDRow = $checkVoteResult->fetch_assoc();
                $voteID = $voteIDRow["VoteID"];

                if ($voteIDRow["Vote"] != $vote) {
                    $updateStmt = $conn->prepare("UPDATE descriptor_votes SET Vote = ? WHERE VoteID = ?");
                    $updateStmt->bind_param("ii", $vote, $voteID);
                    $updateStmt->execute();
                }
            }
        }

        $stmt = $conn->prepare("SELECT SUM(CASE WHEN Vote = 1 THEN 1 ELSE 0 END) AS upvotes, SUM(CASE WHEN Vote = 0 THEN 1 ELSE 0 END) AS downvotes FROM descriptor_votes WHERE BeatmapID = ? AND DescriptorID = ?");
        $stmt->bind_param('ii', $beatmapID, $descriptorID);
        $stmt->execute();
        $result = $stmt->get_result();
        $voteData = $result->fetch_assoc();

        $upvotes = (int)$voteData['upvotes'];
        $downvotes = (int)$voteData['downvotes'];
        $net = $upvotes - $downvotes;

        if ($net > 0) {
            $stmt = $conn->prepare("
                INSERT INTO beatmap_descriptors (BeatmapID, DescriptorID, Weight)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE Weight = VALUES(Weight)
            ");

            $stmt->bind_param('iid', $beatmapID, $descriptorID, $net);
            $stmt->execute();
        } else {
            $stmt = $conn->prepare("
                DELETE FROM beatmap_descriptors
                WHERE BeatmapID = ? AND DescriptorID = ?
            ");

            $stmt->bind_param('ii', $beatmapID, $descriptorID);
            $stmt->execute();
        }
    }

    $placeholders = implode(',', array_fill(0, count($beatmaps), '?'));
    $types = str_repeat('i', count($beatmaps)) . 'i';
    $params = array_merge($beatmaps, array($descriptorID));

    $stmt = $conn->prepare("SELECT SUM(CASE WHEN Vote = 1 THEN 1 ELSE 0 END) AS upvotes, SUM(CASE WHEN Vote = 0 THEN 1 ELSE 0 END) AS downvotes FROM descriptor_votes WHERE BeatmapID IN ({$placeholders}) AND DescriptorID = ?");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $voteData = $stmt->get_result()->fetch_assoc();

    $stmt = $conn->prepare("SELECT DISTINCT users.Username FROM descriptor_votes INNER JOIN users ON descriptor_votes.UserID = users.UserID WHERE descriptor_votes.BeatmapID IN ({$placeholders}) AND descriptor_votes.DescriptorID = ? AND descriptor_votes.Vote = 1;");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $upvoteUsernames = array();
    while ($row = $result->fetch_assoc()) {
        $upvoteUsernames[] = $row['Username'];
    }

    $stmt = $conn->prepare("SELECT DISTINCT users.Username FROM descriptor_votes INNER JOIN users ON descriptor_votes.UserID = users.UserID WHERE descriptor_votes.BeatmapID IN ({$placeholders}) AND descriptor_votes.DescriptorID = ? AND descriptor_votes.Vote = 0;");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $downvoteUsernames = array();
    while ($row = $result->fetch_assoc()) {
        $downvoteUsernames[] = $row['Username'];
    }

    $beatmapResponses = array();
    foreach ($beatmaps as $bid) {
        $stmt = $conn->prepare("SELECT SUM(CASE WHEN Vote = 1 THEN 1 ELSE 0 END) AS upvotes, SUM(CASE WHEN Vote = 0 THEN 1 ELSE 0 END) AS downvotes FROM descriptor_votes WHERE BeatmapID = ? AND DescriptorID = ?");
        $stmt->bind_param('ii', $bid, $descriptorID);
        $stmt->execute();
        $bVoteData = $stmt->get_result()->fetch_assoc();

        $stmt = $conn->prepare("SELECT users.Username FROM descriptor_votes INNER JOIN users ON descriptor_votes.UserID = users.UserID WHERE descriptor_votes.BeatmapID = ? AND descriptor_votes.DescriptorID = ? AND descriptor_votes.Vote = 1;");
        $stmt->bind_param('ii', $bid, $descriptorID);
        $stmt->execute();
        $bUp = array();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $bUp[] = $r['Username']; }

        $stmt = $conn->prepare("SELECT users.Username FROM descriptor_votes INNER JOIN users ON descriptor_votes.UserID = users.UserID WHERE descriptor_votes.BeatmapID = ? AND descriptor_votes.DescriptorID = ? AND descriptor_votes.Vote = 0;");
        $stmt->bind_param('ii', $bid, $descriptorID);
        $stmt->execute();
        $bDown = array();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) { $bDown[] = $r['Username']; }

        $stmt = $conn->prepare("SELECT Vote FROM descriptor_votes WHERE BeatmapID = ? AND UserID = ? AND DescriptorID = ?;");
        $stmt->bind_param('iii', $bid, $userId, $descriptorID);
        $stmt->execute();
        $uvRow = $stmt->get_result()->fetch_assoc();
        $bUserVote = $uvRow ? (int)$uvRow['Vote'] : null;

        $beatmapResponses[(string)$bid] = array(
            'upvotes' => $bVoteData['upvotes'],
            'downvotes' => $bVoteData['downvotes'],
            'upvoteUsernames' => $bUp,
            'downvoteUsernames' => $bDown,
            'userVote' => $bUserVote
        );
    }

    $userVotes = array_column($beatmapResponses, 'userVote');
    $setUserVote = (count($userVotes) === count($beatmaps) && count(array_unique($userVotes, SORT_REGULAR)) === 1)
        ? $userVotes[0]
        : null;

    $response = array(
        'upvotes' => $voteData['upvotes'],
        'downvotes' => $voteData['downvotes'],
        'upvoteUsernames' => $upvoteUsernames,
        'downvoteUsernames' => $downvoteUsernames,
        'userVote' => $setUserVote,
        'beatmaps' => $beatmapResponses
    );

    echo json_encode($response);
