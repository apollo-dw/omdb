<?php
$PageTitle = "Vote Descriptors";
require '../../header.php';

$map_id = GetIntParam('id', -1);
$set_id = GetIntParam('set', -1);

if ($map_id != -1) {
    $stmt = $conn->prepare("SELECT b.*, s.Title, s.CreatorID FROM `beatmaps` b JOIN beatmapsets s ON b.SetID = s.SetID WHERE `BeatmapID` = ?;");
    $stmt->bind_param("i", $map_id);
    $stmt->execute();
    $beatmap = $stmt->get_result()->fetch_assoc();

    if (is_null($beatmap)) {
        http_response_code(404);
        exit();
    }

    $set_id = (int)$beatmap['SetID'];
} elseif ($set_id != -1) {
    $stmt = $conn->prepare("SELECT * FROM `beatmapsets` WHERE `SetID` = ?;");
    $stmt->bind_param("i", $set_id);
    $stmt->execute();
    $mapset = $stmt->get_result()->fetch_assoc();

    if (is_null($mapset)) {
        http_response_code(404);
        exit();
    }
} else {
    http_response_code(404);
    exit();
}

$stmt = $conn->prepare("SELECT b.*, s.Title, s.CreatorID
                       FROM `beatmaps` b
                       JOIN beatmapsets s ON b.SetID = s.SetID
                       WHERE b.`SetID` = ?
                       ORDER BY b.`Mode`, b.`SR` DESC;");
$stmt->bind_param("i", $set_id);
$stmt->execute();
$result = $stmt->get_result();

$difficulties = [];
$modes = [];
$sampleRow = null;
while ($row = $result->fetch_assoc()) {
    if (is_null($sampleRow)) {
        $sampleRow = $row;
    }
    $difficulties[$row['BeatmapID']] = $row;
    $modes[$row['Mode']] = true;
}

if (is_null($sampleRow)) {
    http_response_code(404);
    exit();
}

$hasMultipleDiffs = count($difficulties) > 1;
$defaultTab = ($map_id != -1 || !$hasMultipleDiffs) ? (string)array_key_first($difficulties) : 'set';
if ($map_id != -1 && isset($difficulties[$map_id])) {
    $defaultTab = (string)$map_id;
}

$title = safe_htmlspecialchars($sampleRow['Title'], ENT_QUOTES);
$creatorName = safe_htmlspecialchars(GetUserNameFromId($sampleRow['CreatorID'], $conn), ENT_QUOTES);
$beatmapIDs = array_keys($difficulties);
$diffCount = count($beatmapIDs);

function generateTreeHTML($tree) {
    $html = '<ul>';
    foreach ($tree as $node) {
        $descriptorID = $node['descriptorID'];
        $isUsable = $node['Usable'];

        $class = $isUsable ? '' : 'class="unusable"';

        $html .= '<li class="descriptor" data-descriptor-id="' . $descriptorID . '"><span ' . $class . ' >' . safe_htmlspecialchars($node['name'], ENT_QUOTES) . '</span>';
        if (isset($node['children'])) {
            $html .= generateTreeHTML($node['children']);
        }
        $html .= '</li>';
    }
    $html .= '</ul>';
    return $html;
}

function buildTree(array &$elements, $parentID = null) {
    $branch = array();
    foreach ($elements as $element) {
        if ($element['parentID'] === $parentID) {
            $children = buildTree($elements, $element['descriptorID']);
            if ($children) {
                $element['children'] = $children;
            }
            $branch[] = $element;
        }
    }
    return $branch;
}

$userVotesByMap = [];
if (!empty($beatmapIDs)) {
    $placeholders = implode(',', array_fill(0, count($beatmapIDs), '?'));
    $types = 'i' . str_repeat('i', count($beatmapIDs));
    $params = array_merge([$userId], $beatmapIDs);

    $stmt = $conn->prepare("SELECT BeatmapID, DescriptorID, Vote FROM descriptor_votes WHERE UserID = ? AND BeatmapID IN ({$placeholders})");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $voteResult = $stmt->get_result();

    while ($voteRow = $voteResult->fetch_assoc()) {
        $userVotesByMap[$voteRow['BeatmapID']][$voteRow['DescriptorID']] = (int)$voteRow['Vote'];
    }
}

$setUserVotes = [];
if ($diffCount > 0) {
    $descriptorVoteMaps = [];
    foreach ($beatmapIDs as $bid) {
        foreach ($userVotesByMap[$bid] ?? [] as $descID => $v) {
            $descriptorVoteMaps[$descID][$bid] = $v;
        }
    }
    foreach ($descriptorVoteMaps as $descID => $votesForDesc) {
        if (count($votesForDesc) === $diffCount) {
            $uniqueVotes = array_unique(array_values($votesForDesc));
            if (count($uniqueVotes) === 1) {
                $setUserVotes[$descID] = $uniqueVotes[0];
            }
        }
    }
}

$modeList = array_keys($modes);
if (!empty($modeList)) {
    $placeholders = implode(',', array_fill(0, count($modeList), '?'));
    $types = str_repeat('i', count($modeList));
    $stmt = $conn->prepare("SELECT descriptorID, name, ShortDescription, parentID, Usable FROM descriptors WHERE Mode IN ({$placeholders}) OR Mode IS NULL");
    $stmt->bind_param($types, ...$modeList);
} else {
    $stmt = $conn->prepare("SELECT descriptorID, name, ShortDescription, parentID, Usable FROM descriptors WHERE Mode IS NULL");
}
$stmt->execute();
$descriptors = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$tree = buildTree($descriptors);
$descriptorTreeHTML = generateTreeHTML($tree);
?>

    <style>
        .tab {
            width: 100%;
            background-color: darkslategray;
            padding: 1.5em;
            box-sizing: border-box;
        }

        .tabbed-container-nav button.active {
            background-color: #4f7f7f;
            color: white;
        }

        .popover {
            display: none;
            position: absolute;
            background-color: darkslategray;
            border: 1px solid #ccc;
            padding: 10px;
            z-index: 1000;
            font-size: 12px;
            overflow-y: auto;
            max-height: 30em;
            margin: 0.5em;
        }

        ul {
            padding: 0;
            margin: 0;
        }

        ul li {
            margin-left: 1em;
        }

        .descriptor span{
            cursor: pointer;
            color: white;
        }

        .descriptor span:hover{
            text-decoration: underline;
        }

        .unusable {
            color: grey !important;
            cursor: revert !important;
        }

        .unusable:hover {
            text-decoration: none !important;
        }

        .descriptor-box {
            border:1px solid white;
            margin-top: 0.5em;
            padding: 1em;
        }

        .descriptor-box h2 {
            margin: 0;
        }

        .descriptor-box .actions {
            font-size: 1.5em;
        }

        .descriptor-box .actions i {
            margin-left: 0.25em;
            cursor:pointer;
            color: grey;
        }

        i.voted {
            color: white !important;
        }

        .descriptor-box .user {
            margin-left: 0.1em;
        }

        .popover li.keyboard-active {
            background-color: rgba(255, 255, 255, 0.15);
            outline: 1px dashed #ccc;
        }
    </style>

    <h1>Descriptor vote for <?php echo "{$title} by {$creatorName}"; ?></h1>
    <a href="../<?php echo $set_id; ?>">Return to mapset</a><br>

    <hr><br>

    <?php if ($hasMultipleDiffs) { ?>
        <div class="tabbed-container-nav">
            <button data-tab="set" onclick="openTab('set')">Mapset (General)</button><?php
            foreach ($difficulties as $beatmapID => $difficulty) {
                echo "<button data-tab=\"{$beatmapID}\" onclick=\"openTab('{$beatmapID}')\">{$difficulty['DifficultyName']}</button>";
            }
            ?>
        </div>
    <?php } ?>

    <?php if ($hasMultipleDiffs) { ?>
        <div id="set" class="tab" style="display:none;">
            <p>
                You can propose and vote on descriptors for <b>every difficulty in <?php echo $title; ?></b> on this page.
            </p>
            <p>
                Misuse of the descriptor feature will result in you being banned. Do not abuse this feature by assigning obviously incorrect descriptors.
            </p>

            <input type="text" class="searchInput" placeholder="Search...">
            <div class="descriptorTreePopover popover">
                <?php echo $descriptorTreeHTML; ?>
            </div>

            <a href="../../descriptors/">View all descriptors</a>

            <div class="descriptor-box-container">
                <?php
                $placeholders = implode(',', array_fill(0, count($beatmapIDs), '?'));
                $types = str_repeat('i', count($beatmapIDs));
                $stmt = $conn->prepare("SELECT d.DescriptorID, d.Name, d.ShortDescription,
                                              SUM(CASE WHEN dv.Vote = 1 THEN 1 ELSE 0 END) AS upvotes,
                                              SUM(CASE WHEN dv.Vote = 0 THEN 1 ELSE 0 END) AS downvotes
                                              FROM descriptor_votes dv
                                              JOIN descriptors d ON dv.DescriptorID = d.DescriptorID
                                              WHERE dv.BeatmapID IN ({$placeholders})
                                                AND dv.DescriptorID IN (
                                                    SELECT DescriptorID
                                                    FROM descriptor_votes
                                                    WHERE BeatmapID IN ({$placeholders})
                                                    GROUP BY DescriptorID
                                                    HAVING COUNT(DISTINCT BeatmapID) = ?
                                                )
                                              GROUP BY d.DescriptorID
                                              ORDER BY (SUM(CASE WHEN dv.Vote = 1 THEN 1 ELSE 0 END) - SUM(CASE WHEN dv.Vote = 0 THEN 1 ELSE 0 END)) DESC;");
                $setTypes = $types . $types . 'i';
                $setParams = array_merge($beatmapIDs, $beatmapIDs, [$diffCount]);
                $stmt->bind_param($setTypes, ...$setParams);
                $stmt->execute();
                $result = $stmt->get_result();

                while ($row = $result->fetch_assoc()) {
                    $voteStmt = $conn->prepare("SELECT
                                                GROUP_CONCAT(DISTINCT CASE WHEN dv.Vote = 1 THEN u1.Username ELSE NULL END SEPARATOR ', ') AS upvoteUsernames,
                                                GROUP_CONCAT(DISTINCT CASE WHEN dv.Vote = 0 THEN u2.Username ELSE NULL END SEPARATOR ', ') AS downvoteUsernames
                                                FROM descriptor_votes dv
                                                LEFT JOIN users u1 ON dv.UserID = u1.UserID
                                                LEFT JOIN users u2 ON dv.UserID = u2.UserID
                                                WHERE dv.BeatmapID IN ({$placeholders}) AND dv.DescriptorID = ?;");
                    $voteTypes = $types . 'i';
                    $voteParams = array_merge($beatmapIDs, [$row["DescriptorID"]]);
                    $voteStmt->bind_param($voteTypes, ...$voteParams);
                    $voteStmt->execute();
                    $voteRow = $voteStmt->get_result()->fetch_assoc();

                    $descID = $row["DescriptorID"];
                    $setVote = $setUserVotes[$descID] ?? null;
                    ?>
                    <div class="descriptor-box" data-descriptor-id="<?php echo $descID; ?>">
                        <h2><?php echo safe_htmlspecialchars($row["Name"], ENT_QUOTES)?></h2>
                        <span class="subText"><?php echo ParseShortLinks($conn, safe_htmlspecialchars($row["ShortDescription"]), false); ?></span> <br>
                        <?php if ($loggedIn) { ?>
                            <div class="actions">
                                <i class="icon-thumbs-up<?php echo ($setVote === 1) ? ' voted' : ''; ?>"></i>
                                <i class="icon-thumbs-down<?php echo ($setVote === 0) ? ' voted' : ''; ?>"></i>
                            </div>
                        <?php } ?>
                        <hr>
                        <b class="upvotes">upvotes (<?php echo $row["upvotes"]?>): </b> <span class="user"><?php echo safe_htmlspecialchars($voteRow['upvoteUsernames'] ?? '', ENT_QUOTES); ?></span>
                        <hr>
                        <b class="downvotes">downvotes (<?php echo $row["downvotes"]?>): </b> <span class="user"><?php echo safe_htmlspecialchars($voteRow['downvoteUsernames'] ?? '', ENT_QUOTES); ?></span>
                    </div>
                <?php } ?>
            </div>
        </div>
    <?php } ?>

    <?php foreach ($difficulties as $beatmapID => $difficulty) {
        $difficultyName = safe_htmlspecialchars($difficulty['DifficultyName'], ENT_QUOTES);
        $userVotes = $userVotesByMap[$beatmapID] ?? [];
        ?>
        <div id="<?php echo $beatmapID; ?>" class="tab" style="display:none;">
            <p>
                You can propose and vote on descriptors for <b><?php echo "{$title} [{$difficultyName}]"; ?></b> on this page.
            </p>
            <p>
                Misuse of the descriptor feature will result in you being banned. Do not abuse this feature by assigning obviously incorrect descriptors.
            </p>

            <input type="text" class="searchInput" placeholder="Search...">
            <div class="descriptorTreePopover popover">
                <?php echo $descriptorTreeHTML; ?>
            </div>

            <a href="../../descriptors/">View all descriptors</a>

            <div class="descriptor-box-container">
                <?php
                $stmt = $conn->prepare("SELECT d.DescriptorID, d.Name, d.ShortDescription,
                                              SUM(CASE WHEN Vote = 1 THEN 1 ELSE 0 END) AS upvotes, SUM(CASE WHEN Vote = 0 THEN 1 ELSE 0 END) AS downvotes
                                              FROM descriptor_votes
                                              JOIN descriptors d on descriptor_votes.DescriptorID = d.DescriptorID
                                              WHERE BeatmapID = ?
                                              GROUP BY DescriptorID
                                              ORDER BY (SUM(CASE WHEN Vote = 1 THEN 1 ELSE 0 END) - SUM(CASE WHEN Vote = 0 THEN 1 ELSE 0 END)) DESC;");
                $stmt->bind_param("i", $beatmapID);
                $stmt->execute();
                $result = $stmt->get_result();

                while ($row = $result->fetch_assoc()) {
                    $voteStmt = $conn->prepare("SELECT
                                                GROUP_CONCAT(DISTINCT CASE WHEN dv.Vote = 1 THEN u1.Username ELSE NULL END SEPARATOR ', ') AS upvoteUsernames,
                                                GROUP_CONCAT(DISTINCT CASE WHEN dv.Vote = 0 THEN u2.Username ELSE NULL END SEPARATOR ', ') AS downvoteUsernames
                                                FROM descriptor_votes dv
                                                LEFT JOIN users u1 ON dv.UserID = u1.UserID
                                                LEFT JOIN users u2 ON dv.UserID = u2.UserID
                                                WHERE dv.BeatmapID = ? AND dv.DescriptorID = ?;");
                    $voteStmt->bind_param('ii', $beatmapID, $row["DescriptorID"]);
                    $voteStmt->execute();
                    $voteRow = $voteStmt->get_result()->fetch_assoc();
                    ?>
                    <div class="descriptor-box" data-descriptor-id="<?php echo $row["DescriptorID"]; ?>">
                        <h2><?php echo safe_htmlspecialchars($row["Name"], ENT_QUOTES)?></h2>
                        <span class="subText"><?php echo ParseShortLinks($conn, safe_htmlspecialchars($row["ShortDescription"]), false); ?></span> <br>
                        <?php if ($loggedIn) { ?>
                            <div class="actions">
                                <i class="icon-thumbs-up<?php echo isset($userVotes[$row["DescriptorID"]]) && ($userVotes[$row["DescriptorID"]] === 1) ? ' voted' : ''; ?>"></i>
                                <i class="icon-thumbs-down<?php echo isset($userVotes[$row["DescriptorID"]]) && ($userVotes[$row["DescriptorID"]] === 0) ? ' voted' : ''; ?>"></i>
                            </div>
                        <?php } ?>
                        <hr>
                        <b class="upvotes">upvotes (<?php echo $row["upvotes"]?>): </b> <span class="user"><?php echo safe_htmlspecialchars($voteRow['upvoteUsernames'] ?? '', ENT_QUOTES); ?></span>
                        <hr>
                        <b class="downvotes">downvotes (<?php echo $row["downvotes"]?>): </b> <span class="user"><?php echo safe_htmlspecialchars($voteRow['downvoteUsernames'] ?? '', ENT_QUOTES); ?></span>
                    </div>
                <?php } ?>
            </div>
        </div>
    <?php } ?>

<script>
    const setID = <?php echo (int)$set_id; ?>;
    const defaultTab = "<?php echo $defaultTab; ?>";
    const isLoggedIn = <?php echo $loggedIn ? 'true' : 'false'; ?>;
    const currentUsername = <?php echo json_encode($loggedIn ? GetUserNameFromId($userId, $conn) : ''); ?>;
    const descriptorMetaCache = {};

    function openTab(tabId) {
        $(".tab").hide();
        $(".tabbed-container-nav button").removeClass("active");
        $(".tabbed-container-nav button[data-tab='" + tabId + "']").addClass("active");
        $("#" + tabId).show();

        const url = new URL(window.location.href);
        if (tabId === "set") {
            url.searchParams.delete("id");
            url.searchParams.set("set", setID);
        } else {
            url.searchParams.delete("set");
            url.searchParams.set("id", tabId);
        }
        window.history.replaceState(null, "", url.toString());
    }

    function parseUserList(span) {
        if (!span || !span.textContent) return [];
        return span.textContent.split(',').map(s => s.trim()).filter(Boolean);
    }

    function getDescriptorMeta(descriptorID) {
        if (descriptorMetaCache[descriptorID]) {
            return descriptorMetaCache[descriptorID];
        }
        const existingBox = document.querySelector(`.descriptor-box[data-descriptor-id="${descriptorID}"]`);
        if (existingBox) {
            const meta = {
                DescriptorID: Number(descriptorID),
                Name: existingBox.querySelector('h2')?.textContent || '',
                ShortDescription: existingBox.querySelector('.subText')?.textContent || ''
            };
            descriptorMetaCache[descriptorID] = meta;
            return meta;
        }
        return { DescriptorID: Number(descriptorID), Name: '', ShortDescription: '' };
    }

    function ensureDescriptorBox(tabEl, descriptorID, meta) {
        const container = tabEl.querySelector('.descriptor-box-container');
        if (!container) return null;

        let box = container.querySelector(`.descriptor-box[data-descriptor-id="${descriptorID}"]`);
        if (box) return box;

        const info = meta || getDescriptorMeta(descriptorID);
        box = document.createElement('div');
        box.className = 'descriptor-box';
        box.dataset.descriptorId = descriptorID;

        const h2 = document.createElement('h2');
        h2.textContent = info.Name;
        box.appendChild(h2);

        const subText = document.createElement('span');
        subText.className = 'subText';
        subText.textContent = info.ShortDescription;
        box.appendChild(subText);
        box.appendChild(document.createElement('br'));

        if (isLoggedIn) {
            const actionsDiv = document.createElement('div');
            actionsDiv.className = 'actions';

            const upvoteIcon = document.createElement('i');
            upvoteIcon.className = 'icon-thumbs-up';

            const downvoteIcon = document.createElement('i');
            downvoteIcon.className = 'icon-thumbs-down';

            actionsDiv.appendChild(upvoteIcon);
            actionsDiv.appendChild(downvoteIcon);
            box.appendChild(actionsDiv);
        }

        box.appendChild(document.createElement('hr'));

        const upvotesB = document.createElement('b');
        upvotesB.className = 'upvotes';
        upvotesB.textContent = 'upvotes (0): ';
        box.appendChild(upvotesB);

        const upvoteUsersSpan = document.createElement('span');
        upvoteUsersSpan.className = 'user';
        box.appendChild(upvoteUsersSpan);

        box.appendChild(document.createElement('hr'));

        const downvotesB = document.createElement('b');
        downvotesB.className = 'downvotes';
        downvotesB.textContent = 'downvotes (0): ';
        box.appendChild(downvotesB);

        const downvoteUsersSpan = document.createElement('span');
        downvoteUsersSpan.className = 'user';
        box.appendChild(downvoteUsersSpan);

        container.appendChild(box);
        bindBoxListeners(tabEl, box);
        return box;
    }

    function computeNextUserVote(box, clickedVote) {
        const upIcon = box.querySelector('.icon-thumbs-up');
        const downIcon = box.querySelector('.icon-thumbs-down');
        if (clickedVote === 1) {
            return upIcon && upIcon.classList.contains('voted') ? null : 1;
        }
        return downIcon && downIcon.classList.contains('voted') ? null : 0;
    }

    function setBoxUserVoteUI(box, nextVote) {
        const upIcon = box.querySelector('.icon-thumbs-up');
        const downIcon = box.querySelector('.icon-thumbs-down');
        if (upIcon) upIcon.classList.toggle('voted', nextVote === 1);
        if (downIcon) downIcon.classList.toggle('voted', nextVote === 0);
    }

    function applyServerCountsToBox(box, response) {
        if (!box || !response) return;

        if (response.upvotes == null && response.downvotes == null) {
            box.remove();
            return;
        }

        const upB = box.querySelector('.upvotes');
        const downB = box.querySelector('.downvotes');
        const upSpan = upB ? upB.nextElementSibling : null;
        const downSpan = downB ? downB.nextElementSibling : null;

        const upUsers = Array.isArray(response.upvoteUsernames) ? response.upvoteUsernames : [];
        const downUsers = Array.isArray(response.downvoteUsernames) ? response.downvoteUsernames : [];

        if (upB) upB.innerHTML = `upvotes (${Number(response.upvotes || 0)}):`;
        if (upSpan) upSpan.textContent = upUsers.join(', ');

        if (downB) downB.innerHTML = `downvotes (${Number(response.downvotes || 0)}):`;
        if (downSpan) downSpan.textContent = downUsers.join(', ');
    }

    function appendCurrentUserVoteToBox(box, nextVote) {
        if (!box || !currentUsername) return;

        const upB = box.querySelector('.upvotes');
        const downB = box.querySelector('.downvotes');
        const upSpan = upB ? upB.nextElementSibling : null;
        const downSpan = downB ? downB.nextElementSibling : null;

        let upUsers = parseUserList(upSpan).filter(u => u !== currentUsername);
        let downUsers = parseUserList(downSpan).filter(u => u !== currentUsername);

        if (nextVote === 1) {
            upUsers.push(currentUsername);
        } else if (nextVote === 0) {
            downUsers.push(currentUsername);
        }

        if (upB) upB.innerHTML = `upvotes (${upUsers.length}):`;
        if (upSpan) upSpan.textContent = upUsers.join(', ');

        if (downB) downB.innerHTML = `downvotes (${downUsers.length}):`;
        if (downSpan) downSpan.textContent = downUsers.join(', ');

        setBoxUserVoteUI(box, nextVote);
    }

    function syncAllTabsAfterVote(sourceTabEl, descriptorID, clickedVote, response) {
        const meta = getDescriptorMeta(descriptorID);
        const sourceBox = sourceTabEl.querySelector(`.descriptor-box[data-descriptor-id="${descriptorID}"]`);
        const nextVote = sourceBox ? computeNextUserVote(sourceBox, clickedVote) : clickedVote;

        if (sourceBox) {
            setBoxUserVoteUI(sourceBox, nextVote);
            applyServerCountsToBox(sourceBox, response);
        }

        const isSourceSet = sourceTabEl.id === 'set';
        document.querySelectorAll('.tab').forEach(tabEl => {
            if (tabEl === sourceTabEl) return;

            if (isSourceSet || tabEl.id === 'set') {
                const targetBox = ensureDescriptorBox(tabEl, descriptorID, meta);
                appendCurrentUserVoteToBox(targetBox, nextVote);
            } else {
                const existingBox = tabEl.querySelector(`.descriptor-box[data-descriptor-id="${descriptorID}"]`);
                if (existingBox) {
                    setBoxUserVoteUI(existingBox, nextVote);
                }
            }
        });
    }

    function submitVoteForTab(tabEl, descriptorID, vote) {
        const isSetTab = tabEl.id === 'set';
        const beatmapID = isSetTab ? null : parseInt(tabEl.id, 10);

        $.ajax({
            type: "POST",
            url: isSetTab ? "SubmitSetVote.php" : "SubmitVote.php",
            data: isSetTab
                ? { setID: setID, descriptorID: descriptorID, vote: vote }
                : { beatmapID: beatmapID, descriptorID: descriptorID, vote: vote },
            dataType: "json",
            success: function(response) {
                syncAllTabsAfterVote(tabEl, descriptorID, vote, response);
            },
            error: function(xhr, status, error) {
                console.error('Error submitting vote:', error);
            }
        });
    }

    function bindBoxListeners(tabEl, descriptorBox) {
        const descriptorID = descriptorBox.dataset.descriptorId;
        const upvoteIcon = descriptorBox.querySelector('.icon-thumbs-up');
        const downvoteIcon = descriptorBox.querySelector('.icon-thumbs-down');

        if (upvoteIcon && downvoteIcon) {
            upvoteIcon.addEventListener('click', () => {
                submitVoteForTab(tabEl, descriptorID, 1);
            });

            downvoteIcon.addEventListener('click', () => {
                submitVoteForTab(tabEl, descriptorID, 0);
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        openTab(defaultTab);

        $(".tab").each(function() {
            const tabEl = this;
            const tab = $(tabEl);

            const searchInput = tab.find('.searchInput')[0];
            const descriptorTreePopover = tab.find('.descriptorTreePopover')[0];
            const descriptorBoxContainer = tab.find('.descriptor-box-container')[0];

            let currentFocusIndex = -1;

            function getVisibleValidItems() {
                return Array.from(descriptorTreePopover.querySelectorAll('li')).filter(li => {
                    const isVisible = li.style.display !== 'none';
                    const isDescriptor = li.classList.contains('descriptor') || li.querySelector('.descriptor');
                    const isUnusable = li.classList.contains('unusable') || li.querySelector('.unusable');
                    return isVisible && (isDescriptor || li.dataset.descriptorId) && !isUnusable;
                });
            }

            function removeActiveStyles(items) {
                items.forEach(item => {
                    item.classList.remove('keyboard-active');
                });
            }

            function setActiveItem(items) {
                removeActiveStyles(items);
                if (currentFocusIndex >= items.length) currentFocusIndex = 0;
                if (currentFocusIndex < 0) currentFocusIndex = items.length - 1;

                if (items[currentFocusIndex]) {
                    const activeItem = items[currentFocusIndex];
                    activeItem.classList.add('keyboard-active');
                    activeItem.scrollIntoView({ block: 'nearest' });
                }
            }

            searchInput.addEventListener('focus', () => {
                descriptorTreePopover.style.display = 'block';
                currentFocusIndex = -1;
            });

            document.addEventListener('click', (event) => {
                if (!descriptorTreePopover.contains(event.target) && event.target !== searchInput) {
                    descriptorTreePopover.style.display = 'none';
                    removeActiveStyles(getVisibleValidItems());
                    currentFocusIndex = -1;
                }
            });

            searchInput.addEventListener('input', () => {
                const searchKeyword = searchInput.value.toLowerCase();
                const listItems = descriptorTreePopover.querySelectorAll('li');

                listItems.forEach(li => {
                    const text = li.textContent.toLowerCase();
                    li.style.display = text.includes(searchKeyword) ? '' : 'none';
                });

                const validItems = getVisibleValidItems();
                if (searchKeyword.trim() !== '') {
                    removeActiveStyles(validItems);
                    currentFocusIndex = -1;
                }
            });

            searchInput.addEventListener('keydown', (e) => {
                const validItems = getVisibleValidItems();

                if (descriptorTreePopover.style.display === 'none' || validItems.length === 0) {
                    return;
                }

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    currentFocusIndex++;
                    setActiveItem(validItems);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    currentFocusIndex--;
                    setActiveItem(validItems);
                } else if (e.key === 'Enter') {
                    e.preventDefault();

                    const rawSearchValue = searchInput.value.trim().toLowerCase();
                    let targetItem = null;

                    const exactMatch = validItems.find(item => {
                        const span = item.querySelector('span');
                        const name = span ? span.textContent.trim().toLowerCase() : '';
                        return name === rawSearchValue;
                    });

                    if (exactMatch) {
                        targetItem = exactMatch;
                    } else if (currentFocusIndex > -1 && validItems[currentFocusIndex]) {
                        targetItem = validItems[currentFocusIndex];
                    } else if (validItems.length === 1) {
                        targetItem = validItems[0];
                    }

                    if (targetItem) {
                        const targetEl = targetItem.classList.contains('descriptor') ? targetItem : targetItem.querySelector('.descriptor') || targetItem;
                        const descriptorID = targetEl.dataset.descriptorId;

                        if (descriptorID) {
                            handleDescriptorClick(descriptorID);
                            searchInput.value = '';
                            searchInput.dispatchEvent(new Event('input'));
                        }
                    }
                } else if (e.key === 'Escape') {
                    descriptorTreePopover.style.display = 'none';
                    searchInput.blur();
                }
            });

            descriptorTreePopover.addEventListener('click', function(event) {
                const target = event.target.closest('.descriptor');
                if (!target) return;

                if (target.querySelector('.unusable') || target.classList.contains('unusable')) {
                    event.stopPropagation();
                    return;
                }

                const descriptorID = target.dataset.descriptorId;
                handleDescriptorClick(descriptorID);
                searchInput.value = '';
                searchInput.dispatchEvent(new Event('input'));
                event.stopPropagation();
            });

            tab.find('.descriptor-box').each(function() {
                bindBoxListeners(tabEl, this);
            });

            function handleDescriptorClick(descriptorID) {
                fetch(`GetDescriptor.php?descriptorID=${encodeURIComponent(descriptorID)}`)
                    .then(response => response.json())
                    .then(response => {
                        if (response) {
                            descriptorMetaCache[descriptorID] = {
                                DescriptorID: Number(descriptorID),
                                Name: response.Name,
                                ShortDescription: response.ShortDescription
                            };
                            if (!descriptorBoxContainer.querySelector(`.descriptor-box[data-descriptor-id="${descriptorID}"]`)) {
                                ensureDescriptorBox(tabEl, descriptorID, descriptorMetaCache[descriptorID]);
                            }
                            submitVoteForTab(tabEl, descriptorID, 1);
                        }
                    })
                    .catch(error => console.error(error));
            }
        });
    });
</script>

<?php
require '../../footer.php';
?>
