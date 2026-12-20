<?php
    require_once __DIR__ . '/../../app/base.php';
    $mapset_id = GetIntParam('mapset_id', -1);
    if ($mapset_id == -1) {
        http_response_code(404);
        exit();
    }

    // gives just the similar maps for a diff if wanted but its basically for the select box in similar maps
    // similarMapsSeed is also set by the GetSimilarBeatmaps
    if (isset($_GET['simdiff'])) {
        $similarMaps = GetSimilarBeatmaps($conn, $mapset_id, 8, $similarMapsSeed, GetIntParam('simdiff'));
        RenderSimilarMapCards($conn, $similarMaps);
        exit;
    }

    $foundSet = false;
    $stmt = $conn->prepare("
        SELECT
            b.*,
            s.*,
            mn.Username,
            t.TournamentID,
            t.Acronym AS TournamentAcronym,
            tm.Slot as TournamentSlot,
            ts.Name as TournamentStageName,
            ts.Acronym as TournamentStageAcronym
        FROM `beatmaps` b
        JOIN beatmapsets s ON b.SetID = s.SetID
        LEFT JOIN mappernames mn ON mn.UserID = s.CreatorID
        LEFT JOIN tournament_maps tm ON tm.BeatmapID = b.BeatmapID AND tm.IsCustom = 1
        LEFT JOIN tournaments t ON t.TournamentID = tm.TournamentID
        LEFT JOIN tournament_stages ts ON ts.StageID = tm.StageID
        WHERE b.SetID = ?
        ORDER BY b.Mode, b.SR DESC;
    ");

    $stmt->bind_param("s", $mapset_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $sampleRow = $result->fetch_assoc();
    mysqli_data_seek($result, 0);
    if (!$sampleRow) {
        http_response_code(404);
        exit();
    }

    $PageTitle = $sampleRow['Title'] . " by " . ($sampleRow['Username'] ?? GetUserNameFromId($sampleRow['CreatorID'], $conn));
    $year = date("Y", strtotime($sampleRow['DateRanked']));
    $isLoved = $sampleRow["Status"] == 4;
    $isGraveyarded = $sampleRow["Status"] == -2;
    require '../header.php';

    $stmt = $conn->prepare("SELECT comment, BeatmapID FROM reviews WHERE UserID = ? AND SetID = ?");
    $stmt->bind_param("ii", $userId, $mapset_id);
    $stmt->execute();
    $stmt->store_result();

    $review_comment = "";
    $review_beatmapid = null;
    if ($stmt->num_rows > 0) {
        $stmt->bind_result($review_comment, $review_beatmapid);
        $stmt->fetch();
    }

    $stmt = $conn->prepare("
        SELECT
            (
                SELECT COUNT(*)
                FROM `ratings`
                WHERE BeatmapID IN (SELECT BeatmapID FROM beatmaps WHERE SetID = ?)
            ) AS rating_count,
            (
                SELECT COUNT(*)
                FROM comments
                WHERE SetID = ?
            ) AS comment_count,
            (
                SELECT COUNT(*)
                FROM reviews
                WHERE SetID = ?
            ) AS review_count
    ");
    $stmt->bind_param("sss", $mapset_id, $mapset_id, $mapset_id);
    $stmt->execute();
    $counts = $stmt->get_result()->fetch_assoc();

    $numberOfSetRatings = (int) $counts["rating_count"];
    $commentCount = (int) $counts["comment_count"];
    $reviewCount = (int) $counts["review_count"];

    $stmt = $conn->prepare("SELECT
        mn.Username,
        bc.UserID,
        br.Name AS RoleName,
        bc.MapID,
        b.DifficultyName,
        UserTotalCredits.TotalCredits
    FROM
        beatmapset_credits bc
    LEFT JOIN
        beatmap_roles br ON br.RoleID = bc.RoleID
    LEFT JOIN
        mappernames mn ON mn.UserID = bc.UserID
    LEFT JOIN
        beatmaps b ON b.BeatmapID = bc.MapID
    LEFT JOIN
        (SELECT UserID, COUNT(*) AS TotalCredits FROM beatmapset_credits WHERE SetID = ? GROUP BY UserID) UserTotalCredits ON UserTotalCredits.UserID = bc.UserID
    WHERE
        bc.SetID = ?
    ORDER BY
        UserTotalCredits.TotalCredits DESC,
        mn.Username ASC,
        bc.UserID ASC,
        (CASE WHEN bc.MapID IS NULL OR bc.MapID = 0 THEN 0 ELSE 1 END) ASC,
        br.Name ASC;
    ");
    $stmt->bind_param("ss", $mapset_id, $mapset_id);
    $stmt->execute();
    $roleResult = $stmt->get_result();

    $creditsByUser = [];
    while ($row = $roleResult->fetch_assoc()) {
        $uid = $row['UserID'];
        if (!isset($creditsByUser[$uid])) {
            $creditsByUser[$uid] = [
                'UserID' => $uid,
                'Username' => $row['Username'],
                'TotalCredits' => $row['TotalCredits'],
                'Roles' => []
            ];
        }

        $creditsByUser[$uid]['Roles'][] = [
            'RoleName' => $row['RoleName'],
            'MapID' => $row['MapID'],
            'DifficultyNames' => $row['DifficultyName']
        ];
    }

    $credits = array_values($creditsByUser);

    $stmt->close();

    // blacklisted users should not be able to rate
    $isUserBlacklisted = false;
    $stmt = $conn->prepare("SELECT * FROM blacklist WHERE UserID = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $blacklistResult = $stmt->get_result()->fetch_assoc();
    if ($blacklistResult) {
        $isUserBlacklisted = true;
    }

    $globalYearAverages = [];
    $globalStmt = $conn->query("
        SELECT
            YEAR(`date`) AS RatingYear,
            AVG(Score) AS GlobalAverage
        FROM ratings
        WHERE Score IS NOT NULL
        GROUP BY YEAR(`date`)
    ");
    while ($gRow = $globalStmt->fetch_assoc()) {
        $globalYearAverages[(int)$gRow['RatingYear']] = (float)$gRow['GlobalAverage'];
    }
    $globalStmt->close();

?>

<style>
    table, th, td, tr {
        border-collapse: collapse;
        padding: 0.25em;
        margin: 0;
    }

    th {
        height: 1em;
        text-align:left;
    }

    .text-center {
        text-align: center;
    }

    .dark-bg {
        background-color: #203838;
    }

    .light-bg {
        background-color: DarkSlateGrey;
    }

	.credits-list ul {
		margin: 0.25em;
		padding: 0;
	}

	.credits-list li {
		display: block;
		margin-left: 0;
		margin-bottom: 0.5em;
	}

    <?php
    if ($mapset_id == '269969') {
        ?>
        .star-rating-list:not(.unrated), .starForeground {
            color: #d372ff !important;
        }
        <?php
    }
    ?>
</style>

<h1><a target="_blank" rel="noopener noreferrer" href="https://osu.ppy.sh/s/<?php echo $sampleRow['SetID']; ?>"><?php echo safe_htmlspecialchars($sampleRow['Artist'] . " - " . $sampleRow['Title'], ENT_QUOTES) ?></a></h1>
<span class="subText copyable" style="float: right;">[Mapset<?php echo $sampleRow['SetID']; ?>]</span>
<span class="subText">
    by
    <a href="/profile/<?php echo $sampleRow['CreatorID']; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $sampleRow['CreatorID']; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars(GetUserNameFromId($sampleRow['CreatorID'], $conn), ENT_QUOTES); ?>"/></a>
    <a href="/profile/<?php echo $sampleRow['CreatorID']; ?>"><?php echo safe_htmlspecialchars($sampleRow['CreatorName'] ?? $sampleRow['Username'] ?? GetUserNameFromId($sampleRow['CreatorID'], $conn), ENT_QUOTES); ?></a>
</span>
<hr>

<div class="flex-container column-when-mobile-container">
    <div class="flex-child column-when-mobile" style="text-align: center;">
        <?php $setId = (int)$sampleRow['SetID']; ?>
        <img
        src="https://assets.ppy.sh/beatmaps/<?php echo $setId; ?>/covers/cover.jpg"
        class="mapset-cover"
        data-fallback="0"
        onerror="
            if (this.dataset.fallback === '0') {
                this.dataset.fallback = '1';
                this.src = 'https://b.ppy.sh/thumb/<?php echo $setId; ?>l.jpg';
            } else {
                this.onerror = null;
                this.src = '../assets/img/missing-map-banner.png';
            }
        "
        />
    </div>
    <div class="flex-container flex-child light-bg column-when-mobile column-when-mobile-container mapset-details" style="flex-grow: 1;min-height:8.5em;">
        <div class="flex-child column-when-mobile" style="flex-grow:1;flex-basis:25%;margin:0;box-sizing:border-box;">
            <div style="background-color:#203838;padding:0.25em;box-sizing: border-box;">Mapset Information</div>
            <div style="padding:0.25em;">
                <?php
                if ($isLoved) {
                    echo "Submitted: ";
                }
                elseif ($isGraveyarded) {
                    echo "Last updated: ";
                }
                else {
                    echo "Ranked: ";
                }
                echo date("M jS, Y", strtotime($sampleRow['DateRanked']));
                ?>
                <br>
                <?php
                    $stmt = $conn->prepare("SELECT ROUND(AVG(Score), 2) FROM `ratings` WHERE BeatmapID IN (SELECT BeatmapID FROM beatmaps WHERE SetID=? and Blacklisted = 0)");
                    $stmt->bind_param("s", $mapset_id);
                    $stmt->execute();
                    $averageRating = $stmt->get_result()->fetch_row()[0] ?? "??";
                    $stmt->close();
                ?>

                Average Rating: <b><?php echo $averageRating; ?></b> <span style="font-size:12px;color:grey;">/ 5.00 from <?php echo $numberOfSetRatings; ?> votes</span><br>
                <?php echo getLanguage($sampleRow["Lang"]) . " " . getGenre($sampleRow["Genre"]); ?> <br>

                <?php
                    if ($isLoved) {
                        echo "Loved Mapset";
                    }
                    if ($isGraveyarded) {
                        echo "Graved Mapset";
                    }
                ?>
            </div>
        </div>
        <?php
            $stmt = $conn->prepare("SELECT bn.NominatorID, bn.Mode, mn.Username FROM beatmapset_nominators bn LEFT JOIN mappernames mn ON mn.UserID = bn.NominatorID WHERE bn.SetID = ?");
            $stmt->bind_param("i", $mapset_id);
            $stmt->execute();
            $nominatorResult = $stmt->get_result();

            $nominators = array();
            while ($row = $nominatorResult->fetch_assoc()) {
                $nominatorID = $row["NominatorID"];
                $nominatorName = $row["Username"] ?? GetUserNameFromId($nominatorID, $conn);
                $mode = $row["Mode"];

                if (!isset($nominators[$mode])) {
                    $nominators[$mode] = array();
                }
                $nominators[$mode][$nominatorID] = $nominatorName;
            }

            if (!empty($nominators)) {
        ?>
            <div class="flex-child column-when-mobile" style="flex-grow:1;flex-basis:20%;margin:0;border-left:2px solid #203838;box-sizing:border-box;">
                <div style="background-color:#203838;padding:0.25em;box-sizing: border-box;">Nominators</div>
                <?php
                    echo "<table>";

                    foreach ($nominators as $mode => $modeNominators) {
                        $modeString = getModeIcon((int)$mode);

                        echo "<tr><td class='text-center' style='vertical-align: middle;'>$modeString</td><td style='width:100%;vertical-align: middle;'>";
                        echo "<div style='display:flex;flex-wrap:wrap;gap:0.5rem;'>";

                        foreach ($modeNominators as $nominatorID => $nominatorName) {
                            $escapedNominatorName = safe_htmlspecialchars($nominatorName, ENT_QUOTES);

                            echo "<span style='white-space:nowrap;display:flex;align-items:center;gap:0.25rem;'>
                                    <a href='/profile/$nominatorID'>
                                        <img class='square-thumb' src='https://s.ppy.sh/a/$nominatorID' style='height:24px;width:24px;' title='$escapedNominatorName'>
                                    </a>
                                    <a href='/profile/$nominatorID'>$escapedNominatorName</a>
                                </span>";
                        }

                        echo "</div>";
                        echo "</td></tr>";
                    }

                    echo "</table>";
                ?>
            </div>
        <?php } ?>
            <?php if ($credits) {
                $initialCreditCount = 2;
                $remainingCreditCount = max(0, count($credits) - $initialCreditCount);
                ?>
                <div class="flex-child column-when-mobile mapset-credits-panel" style="flex-grow:1;flex-basis:33%;margin:0;border-left:2px solid #203838;box-sizing:border-box;">
                    <div style="background-color:#203838;flex-basis: 100%;width:100%;padding:0.25em;box-sizing: border-box;">Credits</div>
                    <div class="mapset-credit-list">
                        <?php foreach ($credits as $creditIndex => $credit) {
                            if ($creditIndex === $initialCreditCount) { ?>
                                <details class="mapset-credit-overflow">
                                    <summary><?php echo $remainingCreditCount; ?> more credit<?php echo $remainingCreditCount === 1 ? '' : 's'; ?></summary>
                                    <div class="mapset-credit-list">
                            <?php }

                            $escapedCreditName = safe_htmlspecialchars($credit['Username'] ?? GetUserNameFromId($credit['UserID'], $conn), ENT_QUOTES);
                            ?>
                            <div class="mapset-credit">
                                <a href="/profile/<?php echo $credit['UserID']; ?>">
                                    <img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $credit['UserID']; ?>" alt="" />
                                </a>
                                    <span style="overflow: visible;">
                                        <a href="/profile/<?php echo $credit['UserID']; ?>">
                                            <span class="mapset-credit-username"><?php echo $escapedCreditName; ?></span>
                                        </a>
                                        <span class="roles-container" style="display: block; font-size: 11px; text-wrap: auto;">
                                            <?php
                                            $formattedRoles = [];
                                            foreach ($credit['Roles'] as $role) {
                                                $roleName = safe_htmlspecialchars($role['RoleName'], ENT_QUOTES);
                                                $isPerMap = !empty($role['MapID']) && $role['MapID'] !== '0';

                                                if ($isPerMap) {
                                                    $diffNames = safe_htmlspecialchars($role['DifficultyNames'] ?? ('Difficulty #' . $role['MapID']), ENT_QUOTES);

                                                    $formattedRoles[] = "
                                                        <span class='tooltip-wrapper'>
                                                            <span class='subText'>{$roleName}</span>
                                                            <span class='tooltip-box'>
                                                                {$diffNames}
                                                            </span>
                                                        </span>";
                                                } else {
                                                    $formattedRoles[] = "<span>{$roleName}</span>";
                                                }
                                            }
                                            echo implode(', ', $formattedRoles);
                                            ?>
                                        </span>
                                    </span>

                            </div>
                        <?php } ?>
                        <?php if ($remainingCreditCount > 0) { ?>
                                    </div>
                                </details>
                        <?php } ?>
                    </div>
                </div>
            <?php } elseif ($sampleRow["CreatorID"] == $userId) { ?>
                <div class="flex-child column-when-mobile mapset-credits-panel" style="width:50%;margin:0;border-left:2px solid #203838;box-sizing:border-box;flex-wrap:wrap;">
                    <div style="background-color:#203838;flex-basis: 100%;width:100%;padding:0.25em;box-sizing: border-box;">Credits</div>
                    <div class="credits-list" style="background-color:DarkSlateGrey; padding: 0.25em; margin-bottom:0.5em;text-align: center;">
                        <div style="padding-top:2em; padding-bottom: 2em; font-style: italic;">
                        Your mapset currently has no credits. <b><a href="edit/?id=<?php echo $mapset_id; ?>">Add them?</a></b>
                        </div>
                    </div>
                </div>
            <?php } ?>
    </div>
</div>
<br>
<hr style="margin-bottom:1em;">

<?php
$beatmapRows = [];
$beatmapIDs = [];
$modesToCheck = [];

while ($r = $result->fetch_assoc()) {
    $bid = (int)$r['BeatmapID'];
    if (!isset($beatmapRows[$bid])) {
        $beatmapRows[$bid] = $r;
        $beatmapIDs[] = $bid;
        $modesToCheck[$r['Mode']] = true;
    }
}

$motdBeatmapIDs = [];
if (!empty($sampleRow['DateRanked']) && strtotime($sampleRow['DateRanked']) < strtotime('-3 months')) {
    foreach (array_keys($modesToCheck) as $m) {
        $motdForMode = getMapOfTheDay($conn, $m);
        if ($motdForMode) {
            $motdBeatmapIDs[] = $motdForMode['BeatmapID'];
        }
    }
}

$ratingsByBeatmap = [];
$bucketsByBeatmap = [];
$descriptorsByBeatmap = [];
$tournamentsByBeatmap = [];
$creatorsByBeatmap = [];
$userTagsByBeatmap = [];

if (!empty($beatmapIDs)) {
    $inPlaceholders = implode(',', array_fill(0, count($beatmapIDs), '?'));
    $inTypes = str_repeat('i', count($beatmapIDs));
    $uid = (int) $userId;

    $stmt = $conn->prepare("
        SELECT
            r.BeatmapID,
            MAX(CASE WHEN r.UserID = ? THEN r.Score END) AS user_score,
            COUNT(DISTINCT CASE WHEN r.UserID = ? THEN r.UserID END) AS user_rated_cnt,
            COUNT(DISTINCT CASE
                WHEN ur_to.UserIDTo IS NOT NULL
                 AND (COALESCE(u.IsPrivate, 0) = 0 OR ur_from.UserIDFrom IS NOT NULL)
                THEN r.UserID
            END) AS friend_cnt,
            AVG(CASE
                WHEN ur_to.UserIDTo IS NOT NULL
                 AND (COALESCE(u.IsPrivate, 0) = 0 OR ur_from.UserIDFrom IS NOT NULL)
                THEN r.Score
            END) AS friend_avg
        FROM `ratings` r
        LEFT JOIN `users` u
            ON u.UserID = r.UserID
        LEFT JOIN `user_relations` ur_to
            ON ur_to.UserIDFrom = ?
            AND ur_to.UserIDTo = r.UserID
            AND ur_to.type = 1
        LEFT JOIN `user_relations` ur_from
            ON ur_from.UserIDFrom = r.UserID
            AND ur_from.UserIDTo = ur_to.UserIDFrom
            AND ur_from.type = 1
        WHERE r.BeatmapID IN ({$inPlaceholders})
        GROUP BY r.BeatmapID
    ");
    $types = "iii" . $inTypes;
    $params = array_merge([$uid, $uid, $uid], $beatmapIDs);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $ratingsByBeatmap[(int) $r['BeatmapID']] = $r;
    }
    $stmt->close();

    $defaultBuckets = [
        "0.0" => ["weighted" => 0.0, "count" => 0],
        "0.5" => ["weighted" => 0.0, "count" => 0],
        "1.0" => ["weighted" => 0.0, "count" => 0],
        "1.5" => ["weighted" => 0.0, "count" => 0],
        "2.0" => ["weighted" => 0.0, "count" => 0],
        "2.5" => ["weighted" => 0.0, "count" => 0],
        "3.0" => ["weighted" => 0.0, "count" => 0],
        "3.5" => ["weighted" => 0.0, "count" => 0],
        "4.0" => ["weighted" => 0.0, "count" => 0],
        "4.5" => ["weighted" => 0.0, "count" => 0],
        "5.0" => ["weighted" => 0.0, "count" => 0],
    ];
    foreach ($beatmapIDs as $bid) {
        $bucketsByBeatmap[$bid] = $defaultBuckets;
    }

    $stmt = $conn->prepare("
        SELECT
            r.BeatmapID,
            r.Score,
            COUNT(*) AS cnt,
            SUM(u.Weight) AS weighted
        FROM `ratings` r
        JOIN `users` u ON r.UserID = u.UserID
        WHERE r.BeatmapID IN ({$inPlaceholders})
        GROUP BY r.BeatmapID, r.Score
    ");
    $stmt->bind_param($inTypes, ...$beatmapIDs);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $bid = (int) $r['BeatmapID'];
        $scoreKey = number_format((float) $r['Score'], 1, '.', '');
        if (isset($bucketsByBeatmap[$bid][$scoreKey])) {
            $bucketsByBeatmap[$bid][$scoreKey]['count'] = (int) $r['cnt'];
            $bucketsByBeatmap[$bid][$scoreKey]['weighted'] = (float) $r['weighted'];
        }
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT
            bd.BeatmapID,
            bd.DescriptorID,
            d.Name,
            d.ShortDescription
        FROM beatmap_descriptors bd
        JOIN descriptors d ON bd.DescriptorID = d.DescriptorID
        WHERE bd.BeatmapID IN ({$inPlaceholders})
        ORDER BY bd.BeatmapID, bd.Weight DESC, bd.DescriptorID
    ");
    $stmt->bind_param($inTypes, ...$beatmapIDs);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $bid = (int) $r['BeatmapID'];
        if (!isset($descriptorsByBeatmap[$bid])) {
            $descriptorsByBeatmap[$bid] = [];
        }
        if (count($descriptorsByBeatmap[$bid]) < 10) {
            $descriptorsByBeatmap[$bid][] = $r;
        }
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT
            tm.BeatmapID,
            t.TournamentID,
            t.Acronym
        FROM tournament_maps tm
        INNER JOIN tournaments t ON tm.TournamentID = t.TournamentID
        WHERE tm.BeatmapID IN ({$inPlaceholders})
        ORDER BY t.StartDate
    ");
    $stmt->bind_param($inTypes, ...$beatmapIDs);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $bid = (int) $r['BeatmapID'];
        $tournamentsByBeatmap[$bid][(int) $r['TournamentID']] = $r['Acronym'];
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT BeatmapID, CreatorID
        FROM beatmap_creators
        WHERE BeatmapID IN ({$inPlaceholders})
    ");
    $stmt->bind_param($inTypes, ...$beatmapIDs);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $creatorsByBeatmap[(int) $r['BeatmapID']][] = $r['CreatorID'];
    }
    $stmt->close();

    if ($loggedIn && !$isUserBlacklisted) {
        $stmt = $conn->prepare("
            SELECT
                BeatmapID,
                GROUP_CONCAT(Tag SEPARATOR ', ') AS AllTags
            FROM rating_tags
            WHERE UserID = ?
              AND BeatmapID IN ({$inPlaceholders})
            GROUP BY BeatmapID
        ");
        $types = "i" . $inTypes;
        $params = array_merge([$uid], $beatmapIDs);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $userTagsByBeatmap[(int) $r['BeatmapID']] = $r['AllTags'];
        }
        $stmt->close();
    }
}

foreach ($beatmapRows as $row) {
    $beatmapID = (int) $row["BeatmapID"];
    $blackListed = $row["Blacklisted"];
    $hasCharted = $row["ChartYearRank"] != null;

    $summaryRow = $ratingsByBeatmap[$beatmapID] ?? null;
    $userHasRatedThis = ((int) ($summaryRow["user_rated_cnt"] ?? 0)) === 1;
    $userMapRating = ($summaryRow["user_score"] ?? null) !== null ? $summaryRow["user_score"] : -1;

    $friendRatingCount = (int) ($summaryRow["friend_cnt"] ?? 0);
    $friendRatingAvg = $summaryRow["friend_avg"] ?? null;
    $hasFriendsRatings = $loggedIn && $friendRatingCount > 0;

    $scoreBuckets = $bucketsByBeatmap[$beatmapID];
    $totalRatings = 0;
    $weightedScoreSum = 0.0;
    $weightSum = 0.0;

    foreach ($scoreBuckets as $scoreStr => $data) {
        $totalRatings += $data["count"];
        $weightedScoreSum += ((float) $scoreStr) * $data["weighted"];
        $weightSum += $data["weighted"];
    }

    $maxRating = max(array_column($scoreBuckets, "weighted"));
    $maxRating = max($maxRating, 5);
    $averageRating = ($totalRatings > 0 && $weightSum > 0)
        ? number_format($weightedScoreSum / $weightSum, 2)
        : 2.5;

    $tournaments = $tournamentsByBeatmap[$beatmapID] ?? [];
    $creators = $creatorsByBeatmap[$beatmapID] ?? [];
    $allTags = safe_htmlspecialchars($userTagsByBeatmap[$beatmapID] ?? "", ENT_QUOTES, "ISO-8859-1");
?>

    <div class="flex-container difficulty-container alternating-bg" >

        <?php if (count($tournaments) > 0) { ?>
        <div class="hideOnMobile" style="position: relative; width: 0; align-self: center; flex-grow: 0;">
            <div style="position: absolute; transform: translateY(-50%); margin-left: 1em;">
                <div class="tooltip-wrapper tooltip-left">
                    <i class="icon-trophy" style="font-size: 1.5em;"></i>
                    <div class="tooltip-box">
                        Featured in
                        <?php
                            $links = [];
                            foreach ($tournaments as $tournamentID => $acronym) {
                                $links[] = '<a href="/tournament/?id=' . (int)$tournamentID . '">' .
                                    htmlspecialchars($acronym) .
                                    '</a>';
                            }
                            echo implode(', ', $links);
                        ?>
                    </div>
                </div>
            </div>
        </div>
        <?php } ?>

        <div class="flex-child diffBox" style="text-align:center;width:20%;">
            <?php if (in_array($row["BeatmapID"], $motdBeatmapIDs)) { ?>
            <span class="tooltip-wrapper">
                <span class="badge" style="background-color: #c6c69f;" title="Map of the Day">MOTD</span>
                <span class="tooltip-box">
                    Random map of the day
                </span>
            </span>
            <?php } ?>
            <span style="position:relative;top:2px;">
                <?php echo getModeIcon($row['Mode']); ?>
            </span>
            <a href="https://osu.ppy.sh/b/<?php echo $row['BeatmapID']; ?>" target="_blank" rel="noopener noreferrer" <?php if ($row["ChartRank"] <= $BOLDED_MAP_CHART_RANK_BOUNDARY && !is_null($row["ChartRank"])) {
                echo "class='bolded-map'";
            }?>>
                <span style="word-break: break-word;"><?php echo safe_htmlspecialchars($row['DifficultyName'], ENT_QUOTES); ?></span>
            </a>
            <a href="osu://b/<?php echo $row['BeatmapID']; ?>"><i class="icon-download-alt"></i></a>
            <span class="subText"><?php echo number_format((float)$row['SR'], 2, '.', ''); ?>*</span>
            <br>
            <?php
                $creatorStmt = $conn->prepare("SELECT CreatorID FROM beatmap_creators WHERE BeatmapID = ?");
                $creatorStmt->bind_param('i', $row['BeatmapID']);
                $creatorStmt->execute();
                $creatorsResult = $creatorStmt->get_result();
                $creators = [];

                while ($creator = $creatorsResult->fetch_assoc()) {
                    $creators[] = $creator['CreatorID'];
                }

                if (!(in_array($row['CreatorID'], $creators) && count($creators) == 1) || $mapset_id == 2371923) {
                    ?>
                    <span class="subText">mapped by <?php RenderBeatmapCreators($row['BeatmapID'], $conn); ?></span><br>
                    <?php
                }
            ?>
            <?php
                if ($row["TournamentID"]) {
                ?>
                    <span class="subText">Custom <?php echo $row["TournamentSlot"]; ?> for <a href="/tournament/?id=<?php echo $row["TournamentID"]; ?>&stage=<?php echo $row["TournamentStageAcronym"] ?>"><?php echo $row["TournamentAcronym"] . " " . $row["TournamentStageName"]; ?></a></span>
                <?php
                }
            ?>
        </div>
		<div class="flex-child diffBox" style="width:0;text-align:center;">
			<?php
            if ($totalRatings > 0 && !$blackListed) {
                ?>
				<div class="mapsetRankingDistribution">

                    <?php
                    foreach (array_reverse($scoreBuckets, true) as $score => $data) {

                        $height = ($data["weighted"] / $maxRating) * 90;
                        $count = $data["count"];
                        ?>

                        <div class="tooltip-wrapper" style="width: calc(100% / 11);">
                            <div
                                class="mapsetRankingDistributionBar"
                                style="height: <?php echo $height; ?>%;"
                            >
                        </div>
                            <div class="tooltip-box" style="transform: rotate(180deg);">
                                <?php echo $score; ?>★ <br> <?php echo $count; ?> vote<?php if ($count !== 1) {
                                    echo "s";
                                } ?>
                            </div>
                        </div>

                    <?php } ?>

                </div>
				<span class="subText" style="width:100%;">Rating Distribution</span>
				<?php
            }
            ?>
		</div>
		<div class="flex-child diffBox" style="width:0;text-align:center;">
            <?php
                $stmt = $conn->prepare("
                    SELECT
                        YEAR(`date`) AS RatingYear,
                        AVG(Score) AS AverageScore,
                        COUNT(*) AS RatingCount
                    FROM ratings
                    WHERE BeatmapID = ?
                    AND Score IS NOT NULL
                    GROUP BY YEAR(`date`)
                    ORDER BY RatingYear ASC
                ");
                $stmt->bind_param("i", $row['BeatmapID']);
                $stmt->execute();
                $trendResult = $stmt->get_result();

                $validYears = [];
                while ($trendRow = $trendResult->fetch_assoc()) {
                    if ((int)$trendRow['RatingCount'] >= 3) {
                        $trendYear = (int)$trendRow['RatingYear'];
                        $mapAvg = (float)$trendRow['AverageScore'];
                        $globalAvg = $globalYearAverages[$trendYear] ?? $mapAvg;

                        $validYears[$trendYear] = [
                            'MapAverage' => $mapAvg,
                            'Delta' => round($mapAvg - $globalAvg, 2),
                        ];
                    }
                }
                $stmt->close();

                if (count($validYears) >= 2 && !$blackListed) {
                    $firstValidYear = min(array_keys($validYears));
                    $lastValidYear = max(array_keys($validYears));

                    $ratingTrends = [];
                    $lastValidTrend = null;

                    for ($trendYear = $firstValidYear; $trendYear <= $lastValidYear; $trendYear++) {
                        if (isset($validYears[$trendYear])) {
                            $lastValidTrend = $validYears[$trendYear];
                        }

                        $ratingTrends[] = [
                            'RatingYear' => $trendYear,
                            'Delta' => $lastValidTrend['Delta'],
                        ];
                    }

                    $svgW = 200;
                    $svgH = 50;
                    $padX = 8;
                    $padY = 6;
                    $plotW = $svgW - ($padX * 2);
                    $plotH = $svgH - ($padY * 2);

                    $deltas = array_column($ratingTrends, 'Delta');
                    $rawMin = min($deltas);
                    $rawMax = max($deltas);

                    $minScale = floor((($rawMin - 0.05) + 1e-9) * 10) / 10;
                    $maxScale = ceil((($rawMax + 0.05) - 1e-9) * 10) / 10;
                    $scaleRange = round($maxScale - $minScale, 2);

                    $zeroLineY = null;
                    if ($scaleRange > 0 && $minScale <= 0 && $maxScale >= 0) {
                        $zeroNormalized = (0.0 - $minScale) / $scaleRange;
                        $zeroLineY = round($padY + $plotH - ($zeroNormalized * $plotH), 1);
                    }

                    $count = count($ratingTrends);
                    $points = [];
                    $polylineCoords = [];

                    foreach ($ratingTrends as $i => $trend) {
                        $trendYear = $trend['RatingYear'];
                        $delta = $trend['Delta'];

                        $x = $padX + ($i / ($count - 1)) * $plotW;

                        $normalized = ($scaleRange > 0) ? ($delta - $minScale) / $scaleRange : 0.5;
                        $y = $padY + $plotH - ($normalized * $plotH);

                        $xRounded = round($x, 1);
                        $yRounded = round($y, 1);

                        $polylineCoords[] = "{$xRounded},{$yRounded}";

                        $formattedDelta = ($delta > 0 ? '+' : '') . number_format($delta, 2);

                        $points[] = [
                            'xPct' => round(($x / $svgW) * 100, 2),
                            'yPct' => round(($y / $svgH) * 100, 2),
                            'year' => $trendYear,
                            'delta' => $formattedDelta,
                        ];
                    }
                    ?>
                    <div class="mapsetRatingTrend">
                        <svg viewBox="0 0 <?php echo $svgW; ?> <?php echo $svgH; ?>" preserveAspectRatio="none" class="ratingTrendSvg">
                            <line x1="0" y1="<?php echo $padY; ?>" x2="<?php echo $svgW; ?>" y2="<?php echo $padY; ?>" class="ratingTrendGrid" />
                            <line x1="0" y1="<?php echo $svgH / 2; ?>" x2="<?php echo $svgW; ?>" y2="<?php echo $svgH / 2; ?>" class="ratingTrendGrid" />
                            <line x1="0" y1="<?php echo $svgH - $padY; ?>" x2="<?php echo $svgW; ?>" y2="<?php echo $svgH - $padY; ?>" class="ratingTrendGrid" />

                            <?php if ($zeroLineY !== null) { ?>
                                <line x1="0" y1="<?php echo $zeroLineY; ?>" x2="<?php echo $svgW; ?>" y2="<?php echo $zeroLineY; ?>" class="ratingTrendZeroLine" />
                            <?php } ?>

                            <polyline
                                fill="none"
                                points="<?php echo implode(' ', $polylineCoords); ?>"
                                class="ratingTrendLine"
                            />
                        </svg>

                        <?php foreach ($points as $pt) { ?>
                            <div class="tooltip-wrapper ratingTrendPointWrapper" style="left: <?php echo $pt['xPct']; ?>%; top: <?php echo $pt['yPct']; ?>%;">
                                <div class="ratingTrendPoint"></div>
                                <div class="tooltip-box">
                                    <?php echo $pt['year']; ?>: <?php echo $pt['delta']; ?>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                    <span class="subText" style="width:100%;">Rating Trend</span>
                    <?php
                }
            ?>
		</div>
		<div class="flex-child diffBox" style="text-align:right;width:25%;">
			<?php if (!$blackListed) { ?>
				<?php
                $averageRating = number_format((float)$averageRating, 2);
                if ($totalRatings > 0) {
                    ?>
					Rating: <b><?php echo $averageRating; ?></b> <span class="subText">/ 5.00 from <span style="color:white"><?php echo $totalRatings; ?></span> votes</span><br>
					<?php
                }
                if ($hasFriendsRatings) {
                    ?>
					Friend Rating: <b style="color:#e79ac1;"><?php echo number_format((float)$friendRatingAvg, 2); ?></b> <span class="subText">/ 5.00 from <span style="color:white"><?php echo $friendRatingCount; ?></span> votes</span><br>
					<?php
                }
                if ($hasCharted) {
                    ?>
					Ranking:
					<b>#<?php echo $row["ChartYearRank"]; ?></b> for <a href="/charts/?y=<?php echo $year;?>&p=<?php echo ceil($row["ChartYearRank"] / 50); ?>"><?php echo $year;?></a><?php if (!is_null($row["ChartRank"])) { ?>,
					<b>#<?php echo $row["ChartRank"]; ?></b> <a href="/charts/?y=all-time&p=<?php echo ceil($row["ChartRank"] / 50); ?>">overall</a><?php } ?><br>
					<?php
                }
                ?>
			<?php } else { ?>
				<b>This difficulty has been blacklisted from OMDB charts.</b> <br>
				Ratings on this difficulty are private.
			<?php } ?>
			<span class="map-descriptors">
				<table style="margin-left: auto;">
					<tr>
						<th style="padding: 0;display: inline;">
							<span class="subText" style="font-weight:normal;">
                                <?php echo BuildDescriptorLinks($conn, $descriptorsByBeatmap[$beatmapID] ?? []); ?>
                            </span>
						</th>
						<?php if ($loggedIn) { ?>
						<th style="padding:0;padding-left:0.5em;">
							<a href="descriptor-vote/?id=<?php echo $row["BeatmapID"]; ?>"><i class="icon-plus"></i></a>
						</th>
						<?php } ?>
					</tr>
				</table>
			</span>
		</div>
		<div class="flex-child diffBox" style="width:5%;text-align:left;">
			<?php
            $allTags = "";
            if ($loggedIn && !$isUserBlacklisted) {
                $selectStmt = $conn->prepare("SELECT GROUP_CONCAT(Tag SEPARATOR ', ') AS AllTags FROM rating_tags WHERE UserID = ? AND BeatmapID = ?");
                $selectStmt->bind_param("ii", $userId, $beatmapID);
                $selectStmt->execute();
                $tags_result = $selectStmt->get_result();
                $tags_row = $tags_result->fetch_assoc();
                $allTags = safe_htmlspecialchars($tags_row['AllTags'] ?? "", ENT_QUOTES, "ISO-8859-1");
                $selectStmt->close();
            ?>
				<span class="identifier" style="display: inline-block;">
					<ol class="star-rating-list <?php if (!$userHasRatedThis) {
                        echo 'unrated';
                    } ?>" beatmapid="<?php echo $row["BeatmapID"]; ?>" rating="<?php echo $userMapRating; ?>">
						<li class="icon-remove" style="opacity:0;"></li>
						<?php for ($i = 1; $i <= 5; $i++) { ?>
							<li class="star icon-star<?php
                            if ($userMapRating == ($i - 0.5)) {
                                echo '-half-empty';
                            } elseif ($userMapRating < $i) {
                                echo '-empty';
                            }
                            ?>" value="<?php echo $i; ?>"></li>
						<?php } ?>
					</ol>
				</span>
				<span class="starRemoveButton <?php if (!$userHasRatedThis) {
                    echo 'disabled';
                } ?>" beatmapid="<?php echo $row["BeatmapID"]; ?>"><i class="icon-remove"></i></span>
				<span class="star-value<?php if (!$userHasRatedThis) {
                    echo ' unrated';
                }  ?>"><?php if ($userHasRatedThis) {
                echo $userMapRating;
                } else {
                echo '&ZeroWidthSpace;';
                }  ?></span>
				<select class="star-rating-list-mobile" beatmapid="<?php echo $row["BeatmapID"]; ?>">
					<option value="-2" <?php if ($userMapRating == -1) {
                        echo "selected";
                    } ?>>...</option>
					<?php for ($i = 0; $i <= 5; $i += 0.5) {
                        $selected = $userMapRating == $i ? "selected" : "";
                        echo "<option value='{$i}' {$selected}>{$i}</option>";
                    } ?>
				</select>
				<div style="overflow:hidden;text-overflow:ellipsis;">
					<span class="subText tags" beatmapid="<?php echo $row["BeatmapID"]; ?>"><?php echo $allTags; ?></span>
				</div>
				<?php
            }
            ?>
		</div>

		<div class="flex-child diffBox" style="text-align: right;width:0%;display: contents;">
			<?php
                if ($loggedIn) { ?>
			<span class="tag-button" style="min-width: 1em;padding-right:1em;cursor:pointer;" beatmapid="<?php echo $row["BeatmapID"]; ?>"><i class="icon-ellipsis-vertical"></i></span>
			<?php } ?>
		</div>

		<div style="position:absolute;right:20%;padding:0;width:0;height: 0;display:none;" beatmapid="<?php echo $row["BeatmapID"]; ?>">
            <div class="tag-input" style="left:0.5em;bottom:-2.6em;padding:0.5em;position:absolute;background-color:DarkSlateGrey;min-width:16em;min-height:4em;text-align:center;display:flex;flex-direction:column;align-items: center;">
                <div>
                    <input class="tag-input-field" style="padding:0;margin: 0 0.5em 0 0;width:10em;" value="<?php echo $allTags;?>">
					<button class="tag-input-submit" style="min-width:0;">Save</button><br>
				</div>
				<span class="subText">separate your tags with commas</span>
                <span class="subText copyable">[Map<?php echo $row['BeatmapID']; ?>]</span>
			</div>
		</div>
    </div>
    <?php
}
?>

<script>
    const tagButtons = document.querySelectorAll('.tag-button');
    tagButtons.forEach(button => {
        button.addEventListener('click', () => {
            const beatmapID = button.getAttribute('beatmapid');
            const tagInputDiv = document.querySelector(`div[beatmapid="${beatmapID}"]`);

            tagInputDiv.style.display = (tagInputDiv.style.display === 'none') ? 'block' : 'none';
        });
    });

    const tagInputSubmitButtons = document.querySelectorAll('.tag-input-submit');
    tagInputSubmitButtons.forEach(button => {
        button.addEventListener('click', () => {
            const beatmapID = button.parentNode.parentNode.parentNode.getAttribute('beatmapid');
            const tagInputField = document.querySelector(`div[beatmapid="${beatmapID}"] input.tag-input-field`);
            const tagsSpan = document.querySelector(`span.tags[beatmapid="${beatmapID}"]`);
            const tags = tagInputField.value;

            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'SubmitTags.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

            xhr.onreadystatechange = function() {
                if (xhr.readyState === XMLHttpRequest.DONE) {
                    if (xhr.status === 200) {
                        console.log(xhr.responseText);
                        tagsSpan.textContent = tags;
                    } else {
                        console.error('Error: ' + xhr.status);
                    }
                }
            };

            xhr.send(`tags=${encodeURIComponent(tags)}&beatmapID=${beatmapID}`);
        });
    });
</script>

<div style="margin-top: 2em;">
    <?php if ($loggedIn) { ?>
        <span class="subText"><a href="edit/?id=<?php echo $mapset_id; ?>"><i class="icon-edit"></i> Propose edit</a></span>
    <?php } ?>
    <span class="subText">
        <?php
            $contributorsStmt = $conn->prepare("SELECT u.UserID, u.Username FROM beatmap_edit_requests er JOIN users u ON er.UserID = u.UserID LEFT JOIN beatmaps b ON er.BeatmapID = b.BeatmapID WHERE er.SetID = ? OR b.SetID = ? GROUP BY u.UserID, u.Username ORDER BY MIN(er.Timestamp) ASC;");
            $contributorsStmt->bind_param("ii", $mapset_id, $mapset_id);
            $contributorsStmt->execute();
            $contributorsResult = $contributorsStmt->get_result();

            $contributor_links = [];

            while ($row = $contributorsResult->fetch_assoc()) {
                $safe_username = htmlspecialchars($row['Username'], ENT_QUOTES, 'UTF-8');
                $contributor_links[] = '<a href="/profile/' . $row['UserID'] . '">' . $safe_username . '</a>';
            }

            if (sizeof($contributor_links) > 0) {
                echo " | contributors: ";
            }

            echo implode(', ', $contributor_links);
        ?>
    </span>
</div>
<hr style="margin-top: 0">

<?php
    $similarMaps = GetSimilarBeatmaps($conn, $mapset_id, 8, $similarMapsSeed);

    $stmt = $conn->prepare("SELECT l.ListID, l.Title, l.UserID, l.Private, mn.Username
        FROM lists l
        LEFT JOIN list_items li ON l.ListID = li.ListID
        LEFT JOIN mappernames mn ON l.UserID = mn.UserID
        LEFT JOIN (
            SELECT ListID, COUNT(*) AS HeartCount
            FROM list_hearts
            GROUP BY ListID
        ) lh ON l.ListID = lh.ListID
        WHERE ((li.SubjectID = ? AND li.Type = 'beatmapset')
            OR (li.SubjectID IN (SELECT BeatmapID FROM beatmaps WHERE SetID = ?) AND li.Type = 'beatmap'))
            AND (l.Private = 0 OR l.UserID = ?)
        GROUP BY l.ListID HAVING COUNT(l.ListID) >= 1
        ORDER BY COALESCE(lh.HeartCount, 0) DESC, COALESCE(l.UpdatedAt, l.CreatedAt) DESC, l.ListID DESC;");

    $stmt->bind_param("iii", $mapset_id, $mapset_id, $userId);
    $stmt->execute();
    $featuredLists = $stmt->get_result();
    $stmt->close();
?>

<section class="mapset-section" aria-label="Discover">
    <div class="feature-strip mapset-feature-strip column-when-mobile-container<?php echo empty($similarMaps) ? '' : ' has-recommendations'; ?>">
        <aside class="feature-strip-sidebar column-when-mobile">
            <div>
                <h3 class="feature-strip-sidebar-title">Featured on lists</h3>
                <hr class="feature-strip-divider">
                <div class="mapset-list-grid">
                    <?php while ($row = $featuredLists->fetch_assoc()) {
                        $stmt = $conn->prepare("SELECT li.* FROM list_items li WHERE `ListID` = ? AND `order` = 1;");
                        $stmt->bind_param("i", $row["ListID"]);
                        $stmt->execute();
                        $item = $stmt->get_result()->fetch_assoc();
                        list($imageUrl) = getListItemDisplayInformation($item, $conn);
                        ?>
                        <div class="mapset-list-card alternating-bg">
                            <a href="/list/<?php echo $row["ListID"]; ?>">
                                <img src="<?php echo $imageUrl; ?>" class="square-thumb" alt="" />
                            </a>
                            <div>
                                <a href="/list/<?php echo $row["ListID"]; ?>"><?php echo safe_htmlspecialchars($row["Title"], ENT_QUOTES); ?></a>
                                <span class="subText">by <a href="/profile/<?php echo $row["UserID"]; ?>"><?php echo safe_htmlspecialchars($row["Username"] ?? GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?></a><?php if (!empty($row["Private"])) {
                                    echo " | private";
                                } ?></span>
                            </div>
                        </div>
                    <?php } ?>
                    <?php if ($featuredLists->num_rows === 0) { ?>
                        <div class="mapset-empty-state">
                            No lists feature this mapset yet.<br>
                            <?php if ($loggedIn) { ?>
                                <a href="/list/edit/"><i class="icon-plus"></i> Create a list</a>
                            <?php } else { ?>
                                <a href="<?php echo safe_htmlspecialchars(FetchOsuOauthLink($env['OSU_CLIENT_ID'], $_SERVER['REQUEST_URI']), ENT_QUOTES); ?>">Log in to create one</a>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </aside>

        <div class="feature-strip-main column-when-mobile mapset-discovery-panel">
            <h3 class="mapset-subsection-title">
                Related beatmaps
                <?php if (!empty($similarMaps)) { ?>
                    to
                    <?php
                        $stmt = $conn->prepare("SELECT BeatmapID, DifficultyName FROM beatmaps WHERE SetID = ? AND Blacklisted = 0 ORDER BY Mode, SR DESC");
                        $stmt->bind_param("i", $mapset_id);
                        $stmt->execute();
                        $diffResult = $stmt->get_result();
                        $diffs = $diffResult->fetch_all(MYSQLI_ASSOC);
                        $stmt->close();

                        if (count($diffs) === 1) {
                            echo "<b>[" . safe_htmlspecialchars(mb_strimwidth($diffs[0]["DifficultyName"], 0, 35, "..."), ENT_QUOTES) . "]</b>";
                        } else {
                            echo '<select id="similarMapsDiffSelect" aria-label="Difficulty used for related beatmaps">';
                            foreach ($diffs as $diffRow) {
                                $selected = $diffRow["BeatmapID"] == $similarMapsSeed["BeatmapID"] ? " selected" : "";
                                echo "<option value=\"{$diffRow["BeatmapID"]}\"{$selected}>[" . safe_htmlspecialchars(mb_strimwidth($diffRow["DifficultyName"], 0, 35, "..."), ENT_QUOTES) . "]</option>";
                            }
                            echo '</select>';
                        }
                    ?>
                <?php } ?>
                <span class="badge">BETA</span>
                <span class="tooltip-wrapper">
                    <span class="mapset-help-icon">?</span>
                    <span class="tooltip-box">
                        This is WIP if u wanna help or just play with the weights and settings, check out
                        <a href="/labs/">Labs</a>.
                    </span>
                </span>
            </h3>
            <div id="similarMapsContainer" class="flex-container map-card-strip feature-strip-map-cards mapset-related-maps">
                <?php RenderSimilarMapCards($conn, $similarMaps); ?>
            </div>
        </div>
    </div>
</section>

<script>
    const similarMapsDiffSelect = document.getElementById('similarMapsDiffSelect');
    if (similarMapsDiffSelect) {
        similarMapsDiffSelect.addEventListener('change', function() {
            const container = document.getElementById('similarMapsContainer');
            container.style.opacity = 0.5;

            const xhttp = new XMLHttpRequest();
            xhttp.onreadystatechange = function() {
                if (xhttp.readyState === XMLHttpRequest.DONE) {
                    if (xhttp.status === 200)
                        container.innerHTML = "<br>" + xhttp.responseText;
                    container.closest('.mapset-feature-strip').classList.toggle('has-recommendations', Boolean(container.querySelector('.map-card')));
                    container.style.opacity = 1;
                }
            };
            xhttp.open("GET", "?simdiff=" + this.value, true);
            xhttp.send();
        });
    }
</script>

<br>
<hr>

<div class="flex-container column-when-mobile-container mapset-discussion-layout">
<div class="flex-child column-when-mobile" style="width:40%;">
    <div style="margin-bottom: 0; padding: 0.25em; background: var(--main-theme-color-darker);">Latest Ratings</div>
    <div id="setRatingsDisplay">
        <?php
        require 'ratings.php';
        ?>
    </div>
</div>

<div class="flex-child column-when-mobile mapset-discussion" style="width:60%;">
    <?php if ($sampleRow['CreatorID'] !== 7960151) { ?>
    <div class="tabbed-container-nav mapset-discussion-tabs" role="tablist" aria-label="Mapset discussion">
        <button type="button" id="comments-tab" class="active" role="tab" aria-selected="true" aria-controls="comments-panel">Comments (<?php echo $commentCount; ?>)</button>
        <button type="button" id="reviews-tab" role="tab" aria-selected="false" aria-controls="reviews-panel" tabindex="-1">Reviews (<?php echo $reviewCount; ?>)</button>
    </div>
    <div id="comments-panel" class="mapset-discussion-panel" role="tabpanel" aria-labelledby="comments-tab">
        <?php if ($loggedIn) { ?>
            <div class="commentComposer">
                <form style="display: flex; flex-direction: column; gap: 0.25em; margin-bottom: 0.25em;">
                    <textarea id="commentForm" name="commentForm" placeholder="Write your comment here!" value="" autocomplete='off'></textarea>
                    <input type='button' name="commentSubmit" id="commentSubmit" value="Post Comment" onclick="submitComment()" />
                </form>
            </div>
        <?php } ?>
        <div id="commentContainer">
			<?php
            $stmt = $conn->prepare("SELECT *, u.IsPatron, mn.Username, u.IsPrivate FROM `comments` c LEFT JOIN mappernames mn ON c.UserID = mn.UserID LEFT JOIN users u ON u.UserID = c.UserID WHERE SetID = ? ORDER BY date DESC");
            $stmt->bind_param("s", $sampleRow["SetID"]);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows != 0) {
                while ($row = $result->fetch_assoc()) {

                    $is_blocked = 0;
                    $is_mutual = 0;
                    if ($loggedIn) {
                        $stmt_relation_to_profile_user = $conn->prepare("
                            SELECT
                                EXISTS (
                                    SELECT 1
                                    FROM user_relations
                                    WHERE UserIDFrom = ?
                                    AND UserIDTo = ?
                                    AND type = 2
                                ) AS is_blocked,

                                (
                                    EXISTS (
                                        SELECT 1
                                        FROM user_relations
                                        WHERE UserIDFrom = ?
                                        AND UserIDTo = ?
                                        AND type = 1
                                    )
                                    AND EXISTS (
                                        SELECT 1
                                        FROM user_relations
                                        WHERE UserIDFrom = ?
                                        AND UserIDTo = ?
                                        AND type = 1
                                    )
                                ) AS is_mutual");

                        $stmt_relation_to_profile_user->bind_param(
                            "iiiiii",
                            $userId, $row["UserID"],
                            $userId, $row["UserID"],
                            $row["UserID"], $userId
                        );
                        $stmt_relation_to_profile_user->execute();
                        $relation = $stmt_relation_to_profile_user->get_result()->fetch_assoc();

                        $is_blocked = (int)$relation["is_blocked"];
                        $is_mutual = (int)$relation["is_mutual"];
                    }

                    if ($is_blocked || ($row["IsPrivate"] && !$is_mutual && $row["UserID"] != $userId)) {
                        continue;
                    }

                    ?>
                    <div class="flex-container flex-child commentHeader">
                        <div class="flex-child" style="height:24px;width:24px;">
                            <a href="/profile/<?php echo $row["UserID"]; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $row["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars($row["Username"] ?? GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?>"/></a>
                        </div>
                        <div class="flex-child">
                            <a href="/profile/<?php echo $row["UserID"]; ?>"><?php echo safe_htmlspecialchars($row["Username"] ?? GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?></a>
                            <?php
                                if ($row["IsPatron"] === 1) {
                                    ?>
                                    <span class="tooltip-wrapper">
                                        <a href="/patron/" style="text-decoration:none;">
                                            <i class="icon-heart" style="color: var(--main-theme-patron-pink)"></i>
                                        </a>
                                        <span class="tooltip-box">
                                            OMDB patron
                                        </span>
                                    </span>
                                    <?php
                                }

                                if ($row["IsPrivate"]) {
                                    ?>
                                    <span class="tooltip-wrapper">
                                        <span class="subText">(private user)</span>
                                        <span class="tooltip-box">
                                            Only this user's mutuals can see their activity on OMDB
                                        </span>
                                    </span>
                                    <?php
                                }
                            ?>
                        </div>
                        <div class="flex-child" style="margin-left:auto;">
                            <?php
                            if ($row["UserID"] == $userId || $isModerator) { ?>
                                <i class="icon-remove removeComment" style="color:#f94141;" value="<?php echo $row["CommentID"]; ?>"></i>
                            <?php }
                            RenderHumanTime($row["date"]); ?>
                        </div>
                    </div>
                    <div class="comment" style="min-width:0;overflow: hidden; background-color: DarkSlateGrey;">
                        <?php
                            echo "<p>" . ParseCommentLinks($conn, $row["Comment"]) . "</p>";
                        ?>
                    </div>
                    <?php
                }
            }
            ?>
        </div>
    </div>
    <div id="reviews-panel" class="mapset-discussion-panel" role="tabpanel" aria-labelledby="reviews-tab" hidden>
		<?php if ($loggedIn) {
            $buttonText = strlen($review_comment) > 0 ? "Edit Review" : "Post Review";
            ?>
            <form style="display: flex; flex-direction: column; gap: 0.25em; margin-bottom: 0.25em;">
                <textarea id="reviewForm" name="reviewForm" placeholder="Write your review here! Reviews are meant for non-meme, serious comments about a map: critiques, analysis, genuine sentiments..." autocomplete='off' style="margin: 0;" rows="8"><?php echo safe_htmlspecialchars($review_comment, ENT_QUOTES, 'UTF-8'); ?></textarea>
                <div style="display: flex; align-items: center;">
                    Show rating for:
                    <select name="review-difficulties" id="review-difficulties" style="flex-grow: 1;">
                        <option value=""
                        <?php if (is_null($review_beatmapid)) {
                        echo "selected";
                        } ?>
                        >
                            All
                        </option>
                        <?php
                            $stmt = $conn->prepare("SELECT DifficultyName, BeatmapID FROM beatmaps WHERE `SetID` = ? AND Blacklisted = 0 ORDER BY SR DESC, Mode ASC;");
                            $stmt->bind_param("i", $mapset_id);
                            $stmt->execute();
                            $result = $stmt->get_result();

                            while ($row = $result->fetch_assoc()) {
                                $selectedString = $review_beatmapid == $row['BeatmapID'] ? "selected" : "";
                                $difficultyName = safe_htmlspecialchars(mb_strimwidth($row['DifficultyName'], 0, 80, "..."), ENT_QUOTES);
                                echo "<option value='{$row['BeatmapID']}' {$selectedString}>{$difficultyName}</option>";
                            }
                        ?>
                    </select>
                </div>
                <input type='button' name="reviewSubmit" id="reviewSubmit" value="<?php echo $buttonText; ?>" onclick="submitReview()" />
            </form>
        <?php } ?>

		<?php
            $stmt = $conn->prepare("
                SELECT
                    r.*,
                    u.IsPatron,
                    u.IsPrivate,
                    rat.Score,
                    b.DifficultyName,
                    (
                        r.FeaturedTimestamp IS NOT NULL
                        AND r.FeaturedTimestamp = (SELECT MAX(FeaturedTimestamp) FROM `reviews`)
                    ) AS IsFeatured
                FROM `reviews` r
                LEFT JOIN `users` u
                    ON r.UserID = u.UserID
                LEFT JOIN `ratings` rat
                    ON r.BeatmapID = rat.BeatmapID
                    AND r.UserID = rat.UserID
                LEFT JOIN `beatmaps` b
                    ON r.BeatmapID = b.BeatmapID
                WHERE r.SetID = ?
                ORDER BY r.date DESC
            ");
            $stmt->bind_param("i", $sampleRow["SetID"]);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows != 0) {

                while ($row = $result->fetch_assoc()) {
                    $is_blocked = 0;
                    $is_mutual = 0;
                    if ($loggedIn) {
                        $stmt_relation_to_profile_user = $conn->prepare("
                            SELECT
                                EXISTS (
                                    SELECT 1
                                    FROM user_relations
                                    WHERE UserIDFrom = ?
                                    AND UserIDTo = ?
                                    AND type = 2
                                ) AS is_blocked,

                                (
                                    EXISTS (
                                        SELECT 1
                                        FROM user_relations
                                        WHERE UserIDFrom = ?
                                        AND UserIDTo = ?
                                        AND type = 1
                                    )
                                    AND EXISTS (
                                        SELECT 1
                                        FROM user_relations
                                        WHERE UserIDFrom = ?
                                        AND UserIDTo = ?
                                        AND type = 1
                                    )
                                ) AS is_mutual");

                        $stmt_relation_to_profile_user->bind_param(
                            "iiiiii",
                            $userId, $row["UserID"],
                            $userId, $row["UserID"],
                            $row["UserID"], $userId
                        );
                        $stmt_relation_to_profile_user->execute();
                        $relation = $stmt_relation_to_profile_user->get_result()->fetch_assoc();

                        $is_blocked = (int)$relation["is_blocked"];
                        $is_mutual = (int)$relation["is_mutual"];
                    }

                    if ($is_blocked || ($row["IsPrivate"] && !$is_mutual && $row["UserID"] != $userId)) {
                        continue;
                    }

                    $stmt = $conn->prepare("
                        SELECT
                            COUNT(*) AS totalHearts,
                            SUM(CASE WHEN UserID = ? THEN 1 ELSE 0 END) AS userLiked,
                            GROUP_CONCAT(UserID) AS heartedUsers
                        FROM review_hearts
                        WHERE ReviewID = ?
                    ");
                    $stmt->bind_param("ii", $userId, $row["ReviewID"]);
                    $stmt->execute();

                    $heartData = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    $reviewHeartCount = (int)$heartData['totalHearts'];
                    $userHasLikedReview = ((int)$heartData['userLiked']) > 0;

                    $heartedUserIds = [];
                    if (!empty($heartData['heartedUsers'])) {
                        $heartedUserIds = array_map('intval', explode(',', $heartData['heartedUsers']));
                    }
                    $heartedUsernames = [];

                    foreach ($heartedUserIds as $uid) {
                        $heartedUsernames[] =
                            "<span style='white-space: nowrap;'>" .
                            safe_htmlspecialchars(GetUserNameFromId($uid, $conn), ENT_QUOTES) .
                            "</span>";
                    }

                    $heartedUsernamesString = implode(", ", $heartedUsernames);

                    ?>
                    <div class="flex-container flex-child commentHeader">
                        <div class="flex-child <?php if ($is_blocked) {
                            echo "faded";
                        } ?>" style="height:24px;width:24px;">
                            <a href="/profile/<?php echo $row["UserID"]; ?>"><img class="square-thumb" src="https://s.ppy.sh/a/<?php echo $row["UserID"]; ?>" style="height:24px;width:24px;" title="<?php echo safe_htmlspecialchars(GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?>"/></a>
                        </div>
                        <div class="flex-child <?php if ($is_blocked) {
                            echo "faded";
                        } ?>">
                            <a href="/profile/<?php echo $row["UserID"]; ?>"><?php echo safe_htmlspecialchars(GetUserNameFromId($row["UserID"], $conn), ENT_QUOTES); ?></a>
                            <?php
                                if ($row["IsPatron"] === 1) {
                                    ?>
                                    <span class="tooltip-wrapper">
                                        <a href="/patron/" style="text-decoration:none;">
                                            <i class="icon-heart" style="color: var(--main-theme-patron-pink)"></i>
                                        </a>
                                        <span class="tooltip-box">
                                            OMDB patron
                                        </span>
                                    </span>
                                    <?php
                                }

                                if ($row["IsFeatured"]) {
                                    ?>
                                    <span class="badge" style="background-color: #c6c69f;" title="Featured">Featured</span>
                                    <?php
                                }

                                if ($row["IsPrivate"]) {
                                    ?>
                                    <span class="tooltip-wrapper">
                                        <span class="subText">(private user)</span>
                                        <span class="tooltip-box">
                                            Only this user's mutuals can see their activity on OMDB
                                        </span>
                                    </span>
                                    <?php
                                }

                                if ($row["Score"]) {
                                    echo RenderRating($row["Score"]);
                                    echo " on " . safe_htmlspecialchars($row["DifficultyName"]);
                                }
                            ?>
                        </div>
                        <div class="flex-child" style="margin-left:auto;">
                            <?php
                            if ($loggedIn && $isModerator) { ?>
                                <i class="icon-star featureReview" style="color:#ff0;cursor: pointer;" value="<?php echo $row["ReviewID"]; ?>"></i>
                            <?php }
                            if ($loggedIn && $isModerator) { ?>
                                <i class="icon-comment convertReview" style="color:#f94141;cursor: pointer;" value="<?php echo $row["ReviewID"]; ?>"></i>
                            <?php }
                            if ($row["UserID"] == $userId || $isModerator) { ?>
                                <i class="icon-remove removeReview" style="color:#f94141;" value="<?php echo $row["ReviewID"]; ?>"></i>
                            <?php }
                            RenderHumanTime($row["date"]); ?>
                        </div>
                    </div>
					<div class="comment" style="min-width:0;overflow: hidden; background-color: DarkSlateGrey;">
						<?php
                            echo "<p>" . ParseCommentLinks($conn, $row["Comment"]) . "</p>";
                        ?>
                            <span class='subText copyable'>[Review<?php echo $row["ReviewID"]; ?>]</span>
                            <div class="tooltip-wrapper" style="float:right;">
                                <span class="subText">[<?php echo $reviewHeartCount; ?>]</span>

                                <?php if ($loggedIn) { ?>
                                    <i
                                        style="cursor: pointer;"
                                        id="review-heart"
                                        class="icon-heart<?php if (!$userHasLikedReview) {
                                            echo "-empty";
                                        } ?>"
                                        value="<?php echo $row["ReviewID"]; ?>"
                                    ></i>
                                <?php } else { ?>
                                    <i class="icon-heart-empty"></i>
                                <?php } ?>

                                <?php if ($heartedUsernamesString) { ?>
                                    <div class="tooltip-box">
                                        <?php echo $heartedUsernamesString; ?>
                                    </div>
                                <?php } ?>
                            </div>
					</div>
					<?php
                }
            }
        ?>

    </div>
    <?php } ?>
</div>
</div>

<script>
    const discussionTabs = document.querySelectorAll('.mapset-discussion-tabs [role="tab"]');
    const discussionPanels = document.querySelectorAll('.mapset-discussion-panel');

    discussionTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            discussionTabs.forEach(otherTab => {
                const isActive = otherTab === tab;
                otherTab.classList.toggle('active', isActive);
                otherTab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                otherTab.tabIndex = isActive ? 0 : -1;
            });

            discussionPanels.forEach(panel => {
                panel.hidden = panel.id !== tab.getAttribute('aria-controls');
            });
        });

        tab.addEventListener('keydown', event => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }

            event.preventDefault();
            const currentIndex = Array.from(discussionTabs).indexOf(tab);
            const direction = event.key === 'ArrowRight' ? 1 : -1;
            const nextIndex = (currentIndex + direction + discussionTabs.length) % discussionTabs.length;
            discussionTabs[nextIndex].click();
            discussionTabs[nextIndex].focus();
        });
    });
</script>

<script>
    function submitComment(){
        var text = $('#commentForm').val();
        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                location.reload();
            }
        };

        if (text.length > 3 && text.length < 8000){
            $('#commentSubmit').prop('disabled', true);
            xhttp.open("POST", "SubmitComment.php", true);
            xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
            xhttp.send("sID=" + <?php echo $sampleRow["SetID"]; ?> + "&comment=" + encodeURIComponent(text));
        }
    }

	function submitReview() {
		var text = document.getElementById('reviewForm').value;
        var beatmapSelect = document.getElementById('review-difficulties');
        var bID = beatmapSelect ? beatmapSelect.value : "";

		if (text.length > 3) {
			document.getElementById('reviewSubmit').disabled = true;

			var xhttp = new XMLHttpRequest();
			xhttp.onreadystatechange = function() {
				if (this.readyState === 4 && this.status === 200) {
					location.reload();
				}
			};

			var sID = "<?php echo $mapset_id; ?>";
			xhttp.open("POST", "SubmitReview.php", true);
			xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
			xhttp.send("sID=" + encodeURIComponent(sID) +
                   "&comment=" + encodeURIComponent(text) +
                   "&bID=" + encodeURIComponent(bID));
		}
	}

    $('#commentForm').keydown(function (event) {
        if ((event.keyCode == 10 || event.keyCode == 13) && event.ctrlKey)
            submitComment();
    });

    $('.tag-input-field').keydown(function (event) {
        if ((event.keyCode == 10 || event.keyCode == 13) && event.ctrlKey)
            $(this).parent().find('.tag-input-submit').click();
    });

    $(".removeComment").click(function(event){
        var $this = $(this);

        if (!confirm("Are you sure you want to remove this comment?")) {
            return;
        }

        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                console.log(this.responseText);
                location.reload();
            }
        };

        xhttp.open("POST", "RemoveComment.php", true);
        xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
        xhttp.send("sID=" + <?php echo $sampleRow["SetID"]; ?> + "&cID=" + $this.attr('value'));
    });

    $(".removeReview").click(function(event){
        var $this = $(this);

        if (!confirm("Are you sure you want to remove this review?")) {
            return;
        }

        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                console.log(this.responseText);
                location.reload();
            }
        };

        xhttp.open("POST", "RemoveReview.php", true);
        xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
        xhttp.send("sID=" + <?php echo $sampleRow["SetID"]; ?> + "&rID=" + $this.attr('value'));
    });

    $(".convertReview").click(function(event){
        var $this = $(this);

        if (!confirm("Are you sure you want to convert this review into a comment?")) {
            return;
        }

        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                console.log(this.responseText);
                location.reload();
            }
        };

        xhttp.open("POST", "ConvertReview.php", true);
        xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
        xhttp.send("sID=" + <?php echo $sampleRow["SetID"]; ?> + "&rID=" + $this.attr('value'));
    });

    $(".featureReview").click(function(event){
        var $this = $(this);

        if (!confirm("Are you sure you want to feature this review?")) {
            return;
        }

        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                console.log(this.responseText);
                location.reload();
            }
        };

        xhttp.open("POST", "FeatureReview.php", true);
        xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
        xhttp.send("sID=" + <?php echo $sampleRow["SetID"]; ?> + "&rID=" + $this.attr('value'));
    });

    function setStarRatingDisplay(element, value) {
        var $this = $(element);
        var $options = $this.find(".star");

        for (var i = 0; i < 5; i++) {
            if (i < value) {
                if (value-0.5 === i) {
                    $options.eq(i).attr('class', 'star icon-star-half-empty');
                } else {
                    $options.eq(i).attr('class', 'star icon-star');
                }
            } else {
                $options.eq(i).attr('class', 'star icon-star-empty');
            }
        }
    }

    $(".star-rating-list").mousemove(function(event){
        var $this = $(this);
        var sel = event.target.value;
        var rating = 0;

        for (var i = 0; i < 5; i++) {
            if (i < sel) {
                if (event.pageX - event.target.getBoundingClientRect().left<= 6 && sel-1 === i) {
                    rating += 0.5;
                } else {
                    rating += 1;
                }
            }
        }

        setStarRatingDisplay(this, rating);
        $this.parent().parent().find('.star-value').html(rating.toFixed(1));
    });

    $(".star-rating-list").mouseleave(function(event){
        var $this = $(this);
        var sel = $this.attr("rating");

        setStarRatingDisplay(this, sel);

        if (sel == -1)
            $this.parent().parent().find('.star-value').html("&ZeroWidthSpace;");
        else
            $this.parent().parent().find('.star-value').html(sel);

    });

    function submitRating(bID, rating, callback) {
        var xhttp = new XMLHttpRequest();
        xhttp.onreadystatechange = function() {
            if (this.readyState == 4) {
                if (this.status == 200) {
                    callback(null, this.responseText);
                } else {
                    callback(new Error('Request failed'));
                }
            }
        };

        xhttp.open("POST", "SubmitRating.php", true);
        xhttp.setRequestHeader("Content-type", "application/x-www-form-urlencoded");
        xhttp.send("bID=" + bID + "&rating=" + rating);
    }

    $(".starRemoveButton").click(function(event){
        var $this = $(this);
        var bID = $(this).attr("beatmapid");


        $this.parent().addClass("faded");
        submitRating(bID, -2, function(error, response) {
            if (!error) {
                $this.addClass("disabled");
                $this.parent().removeClass("faded");
                $this.parent().find('.star-value').html("&ZeroWidthSpace;");
                $this.parent().find('.star-value').addClass("unrated");
                $this.parent().find('.star-rating-list').attr("rating", "");
                $this.parent().find('.identifier').find('.star-rating-list').addClass("unrated");
                setStarRatingDisplay($this.parent().find('.star-rating-list'), -2);
            } else {
                console.error(error);
            }
        });

    });

    $(".star-rating-list").click(function(event){
        var $this = $(this);
        var bID = $(this).attr("beatmapid");
        var sel = event.target.value;
        var rating = 0;

        for (var i = 0; i < 5; i++) {
            if (i < sel) {
                if (event.pageX - event.target.getBoundingClientRect().left <= 6 && sel-1 === i) {
                    rating += 0.5;
                } else {
                    rating += 1;
                }
            }
        }

        $this.attr("rating", rating.toFixed(1));
        $this.parent().addClass("faded");
        submitRating(bID, rating, function(error, response) {
            if (!error) {
                $this.removeClass("unrated");
                $this.parent().removeClass("faded");
                $this.parent().parent().find('.star-value').removeClass("unrated");
                $this.parent().parent().find('.star-value').html(rating.toFixed(1));
                $this.parent().parent().find('.starRemoveButton').removeClass("disabled");
            } else {
                console.error(error);
            }
        });
    });

    $(".star-rating-list-mobile").change(function(event) {
        var $this = $(this);
        var bID = $this.attr("beatmapid");
        var rating = parseFloat($this.val());

        submitRating(bID, rating, function(error, response) {
            if (!error) {
                console.log(response);
            } else {
                console.error(error);
            }
        });
    });

    $('#review-heart').on('click', function() {
        var $this = $(this);
        $.ajax({
            type: 'POST',
            url: 'HeartReview.php',
            data: { rID:  $this.attr('value') },
            dataType: 'json',
            success: function(response) {
                if (response.state === 1) {
                    $('#review-heart').removeClass('icon-heart-empty').addClass('icon-heart');
                } else if (response.state === 0) {
                    $('#review-heart').removeClass('icon-heart').addClass('icon-heart-empty');
                }
            }
        });
    });
</script>

<?php
require '../footer.php';
?>
