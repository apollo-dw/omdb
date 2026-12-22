<?php
    $PageTitle = "Labs | Orphaned Tournament Customs";

    require '../header.php';

    $stmt = $conn->prepare("
        SELECT
            b.BeatmapID,
            b.DifficultyName,
            b.ChartRank,
            b.Rating,
            bs.SetID,
            bs.Artist,
            bs.Title,
            bs.CreatorName,
            bs.CreatorID,
            bs.DateRanked
        FROM beatmap_descriptors bd
        JOIN beatmaps b
            ON b.BeatmapID = bd.BeatmapID
        JOIN beatmapsets bs
            ON bs.SetID = b.SetID
        WHERE bd.DescriptorID = 55
          AND NOT EXISTS (
              SELECT 1
              FROM tournament_maps tm_custom
              WHERE tm_custom.BeatmapID = bd.BeatmapID
                AND tm_custom.IsCustom = 1
          )
        AND b.Mode = 0
        GROUP BY
            b.BeatmapID,
            b.DifficultyName,
            b.ChartRank,
            b.Rating,
            bs.SetID,
            bs.Artist,
            bs.Title,
            bs.CreatorName,
            bs.CreatorID,
            bs.DateRanked
        ORDER BY bs.DateRanked, b.ChartRank IS NULL ASC, b.ChartRank ASC, b.Rating DESC
    ");

    $stmt->execute();
    $result = $stmt->get_result();

    $counter = 0;
?>

<h1>Orphaned Tournament Customs</h1>
<span class="subText">maps with "tournament custom" descriptor that dont have their tournament in omdb</span>
<hr>

<?php
    while ($row = $result->fetch_assoc()) {
        $counter++;
?>

<div class="flex-container chart-container alternating-bg" style="padding:0.5em 0;">

    <div class="flex-child" style="text-align:right;flex:0 0 5%">
        <b><?php echo "#" . $counter; ?></b>
    </div>

    <div class="flex-child" style="flex:0 0 80px;">
        <a href="/mapset/<?php echo (int)$row['SetID']; ?>">
            <img
                src="https://b.ppy.sh/thumb/<?php echo (int)$row['SetID']; ?>l.jpg"
                class="diffThumb"
                style="height:80px;width:80px;"
                onerror="this.onerror=null; this.src='../assets/img/missing-map-thumbnail.png';"
            />
        </a>
    </div>

    <div class="flex-child" style="flex:1 0 60%;">

        <a href="/mapset/<?php echo (int)$row['SetID']; ?>">
            <?php echo safe_htmlspecialchars($row['Artist'], ENT_QUOTES); ?>
            - <?php echo safe_htmlspecialchars($row['Title'], ENT_QUOTES); ?><br>
        </a>

        <a href="/mapset/<?php echo (int)$row['SetID']; ?>">
            <b style="word-break: break-word;">
                <?php echo safe_htmlspecialchars($row['CreatorName'] ?? GetUsernameFromId($row['CreatorID'], $conn), ENT_QUOTES); ?>
            </b>
        </a><br>

        <span class="subText">
            <?php echo safe_htmlspecialchars($row['DifficultyName'] ?? ('Beatmap #' . $row['BeatmapID']), ENT_QUOTES); ?>
        </span>

    </div>

    <div class="flex-child" style="flex: 1 1 1;">
        <span class="subText">
            Date: <span style="color:white;font-weight:bold;"><?php echo $row['DateRanked'] !== null ? date("Y-m-d", strtotime($row['DateRanked'])) : 'N/A'; ?></span><br>
            ChartRank: <span style="color:white;font-weight:bold;"><?php echo $row['ChartRank'] !== null ? '#' . (int)$row['ChartRank'] : 'N/A'; ?></span><br>
            Rating: <span style="color:white;font-weight:bold;"><?php echo $row['Rating'] !== null ? number_format((float)$row['Rating'], 2) : 'N/A'; ?></span>
        </span>
    </div>

</div>

<?php
    }
?>

<?php include '../footer.php'; ?>
