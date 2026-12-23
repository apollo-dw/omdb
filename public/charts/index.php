<?php
    $PageTitle = "Charts";
    require "../header.php";

    $year = ($_GET["y"] ?? "") === "all-time" ? "all-time" : GetIntParam("y", 2026, "NOO");
    $page = GetIntParam("p", 1, "NOO");
    $yearString = $year == "all-time" ? "All Time" : $year;
    $maxPages = 40;

    function generateTreeHTML($tree) {
        $html = '<ul>';
        foreach ($tree as $node) {
            $descriptorID = $node['descriptorID'];
            $isUsable = $node['Usable'];
            $class = $isUsable ? '' : 'class="unusable"';
            $html .= '<li class="descriptor" data-descriptor-id="' . $descriptorID . '"><span ' . $class . ' >' . $node['name'] . '</span>';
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

    function renderPagination($page, $maxPages) {
        $window = 2;
        echo '<div class="pagination">';
        echo '<span onClick="changePage(page-1)'
        ?>
        <span onClick="changePage(page - 1)">&laquo;</span>
        <?php

        for ($i = 1; $i <= $maxPages; $i++) {
            if ($i == 1 || $i == $maxPages || ($i >= $page - $window && $i <= $page + $window)) {
                $activeClass = ($page == $i) ? ' active' : '';
                echo '<span class="pageLink page' . $i . $activeClass . '" data-page="' . $i . '" onClick="changePage(' . $i . ')">' . $i . '</span>';
            } elseif ($i == 2 && $page - $window > 2) {
                echo '<span class="pageLink ellipsis">...</span>';
            } elseif ($i == $maxPages - 1 && $page + $window < $maxPages - 1) {
                echo '<span class="pageLink ellipsis">...</span>';
            }
        }

        echo '<span onClick="changePage(page + 1)">&raquo;</span>';
        echo '</div>';
    }
?>

<h1 id="heading" style="margin-bottom:0;"><?php echo "Highest Rated Maps of " . safe_htmlspecialchars($yearString, ENT_QUOTES, "UTF-8"); ?></h1>
<div id="chart-subheading" class="subText" style="display:none;margin-bottom:0.5em;"></div>

<div id="pagination-top" style="text-align:left;">
    <?php renderPagination($page, $maxPages); ?>
</div>

<div class="flex-container column-when-mobile-container">
    <div id="chart-container" class="flex-item" style="flex: 0 0 75%;">
        <?php include 'chart.php'; ?>
    </div>

    <div style="padding-left:0.5em;" class="flex-item column-when-mobile mobile-filters">
        <?php
            $filterConfig = [
                'defaultYear' => $year
            ];

            require_once __DIR__ . '/../../app/functions/filter/index.php';
        ?>
        <div style="width: 100%; text-align:right;">
            <button id="update-chart-button" value="Update chart" onClick="pressUpdateChartButton()" disabled>
                Update chart
            </button>
        </div>

        <?php
            if ($loggedIn) {
        ?>
        <div id="saved-filters">
            <b>Saved Filters</b>
            <hr>
            <div style="background-color: var(--main-theme-color); padding: 0.5em; text-align: center; cursor: pointer;" onClick="saveCurrentFilter()">
                <i class='icon-plus'></i> Save current filter
            </div>

            <div id="filter-list" style="display: flex; flex-direction: column; gap: 0.5em; margin-top: 0.5em;">
                <?php
                    $stmt = $conn->prepare("SELECT FilterID, Filter, Name, IsDefault FROM chart_filters WHERE UserID = ? ORDER BY CreatedAt DESC");
                    $stmt->bind_param("i", $userId);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    while ($row = $result->fetch_assoc()) {
                        $filterIsDefault = $row['IsDefault'] == 1;
                        ?>
                        <div style="display: flex; background-color: var(--main-theme-color-darker); padding: 0.5em; cursor: pointer;" onClick="loadFilter('<?php echo safe_htmlspecialchars($row['Filter'], ENT_QUOTES, 'UTF-8'); ?>')">
                            <?php echo safe_htmlspecialchars($row['Name'], ENT_QUOTES, 'UTF-8'); ?>
                            <div style="display: flex; gap: 1em; margin-left: auto;">
                                <div style="float: right; cursor: pointer;" onClick="makeDefault('<?php echo safe_htmlspecialchars($row['FilterID'], ENT_QUOTES, 'UTF-8'); ?>'); event.stopPropagation();">
                                    <i class='default-filter-icon icon-home' <?php if (!$filterIsDefault) echo "style='opacity: 0.5;'"; ?>></i>
                                </div>
                                <div style="float: right; cursor: pointer;" onClick="deleteFilter('<?php echo safe_htmlspecialchars($row['FilterID'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo safe_htmlspecialchars($row['Name'], ENT_QUOTES, 'UTF-8'); ?>'); event.stopPropagation();">
                                    <i class='icon-trash'></i>
                                </div>
                            </div>
                        </div>
                        <?php
                    }
                    $stmt->close();
                ?>
            </div>
        </div>
        <?php
            }
        ?>

        <div id="chart-info" style="margin-top: 0.5em;">
            <b>Info</b>
            <hr>
            The chart is based on an implementation of the Bayesian average method. It updates <b>once every day.</b><br><br>
            The next update will happen in <span id="updateText">---</span><br><br>
            Ratings are weighed based on user rating quality. <a href="/wiki/rating_weight">Click here to read more!</a>
        </div>
    </div>
</div>

<div id="pagination-bottom" style="text-align:left;">
    <?php renderPagination($page, $maxPages); ?>
</div>

<script>
    var page = parseInt("<?php echo (int)$page; ?>", 10) || 1;
    var maxPages = <?php echo (int)$maxPages; ?>;

    var orderLabels = {
        "1": "Highest Rated ",
        "2": "Lowest Rated ",
        "3": "Most Rated ",
        "4": "Most Controversial ",
        "5": "Most Underrated "
    };

    var currentPayload = null;

    function updatePaginationHTML(currentPage, totalPages) {
        maxPages = Math.max(1, totalPages);
        if (currentPage > maxPages) {
            page = maxPages;
            currentPage = maxPages;
        }

        var windowSize = 2;
        var html = '<div class="pagination">';
        html += '<span onClick="changePage(page - 1)">&laquo;</span>';

        for (var i = 1; i <= maxPages; i++) {
            if (i == 1 || i == maxPages || (i >= currentPage - windowSize && i <= currentPage + windowSize)) {
                var activeClass = (currentPage == i) ? ' active' : '';
                html += '<span class="pageLink page' + i + activeClass + '" data-page="' + i + '" onClick="changePage(' + i + ')">' + i + '</span>';
            } else if (i == 2 && currentPage - windowSize > 2) {
                html += '<span class="pageLink ellipsis">...</span>';
            } else if (i == maxPages - 1 && currentPage + windowSize < maxPages - 1) {
                html += '<span class="pageLink ellipsis">...</span>';
            }
        }

        html += '<span onClick="changePage(page + 1)">&raquo;</span>';
        html += '</div>';

        document.getElementById('pagination-top').innerHTML = html;
        document.getElementById('pagination-bottom').innerHTML = html;
    }

    window.addEventListener('DOMContentLoaded', (event) => {
        var dynamicTag = document.getElementById('dynamic-max-pages');
        if (dynamicTag) {
            var fetchedMax = parseInt(dynamicTag.getAttribute('data-max-pages'), 10);
            if (!isNaN(fetchedMax) && fetchedMax > 0) {
                updatePaginationHTML(page, fetchedMax);
            }
        }
    });

    function changePage(newPage) {
        var nextPage = parseInt(newPage, 10);
        page = Math.max(Math.min(nextPage, maxPages), 1);
        var payload = currentPayload || window.getOmdbFilterPayload();
        updateChart(payload, page);
    }

    function resetPaginationDisplay(payload) {
        $("#chart-container").removeClass("faded");

        var fetchedMax = $('#chart-container').find('#dynamic-max-pages').attr('data-max-pages');
        if (fetchedMax) {
            maxPages = parseInt(fetchedMax, 10) || 50;
        }
        updatePaginationHTML(page, maxPages);

        $(".pageLink").removeClass("active");
        $("[data-page='" + page + "']").addClass("active");

        var year = payload ? String(payload.year) : "all-time";
        var order = payload ? String(payload.order) : "1";
        var tokens = payload ? payload.tokens : [];

        var orderString = orderLabels[order] || "Highest Rated ";
        var genreName = "";
        var languageName = "";
        var headingSkip = [];

        tokens.forEach(function(t) {
            if (t.type === "genre" && !t.exclude) {
                genreName = t.name + " ";
                headingSkip.push("genre");
            }
            if (t.type === "language" && !t.exclude) {
                languageName = t.name + " ";
                headingSkip.push("language");
            }
        });

        var yearString = (year === "all-time") ? "All Time" : year;
        $("#heading").html(orderString + languageName + genreName + "Maps of " + yearString);

        var summary = window.describeOmdbFilters ? window.describeOmdbFilters(payload || { tokens: [] }, { skip: headingSkip }) : [];
        $("#chart-subheading").html(summary.join(" | ")).toggle(summary.length > 0);

        window.scrollTo({ top: 0, behavior: "smooth" });
    }

    function pressUpdateChartButton() {
        var payload = window.getOmdbFilterPayload();
        currentPayload = payload;
        page = 1;
        updateChart(payload, page);
        $("#update-chart-button").prop("disabled", true);
    }

    $(document).on("omdbFiltersSubmitted", function(event, payload) {
        $("#update-chart-button").prop("disabled", false);
    });

    function updateChart(payload, currentPage) {
        $("#chart-container").addClass("faded");

        var tokensJSON = encodeTokens(payload.tokens);

        var urlParams = new URLSearchParams();
        urlParams.set("y", payload.year);
        urlParams.set("p", currentPage);
        urlParams.set("o", payload.order);

        if (payload.tokens.length > 0) {
            urlParams.set("tokens", tokensJSON);
        }

        window.history.replaceState({}, document.title, "?" + urlParams.toString());

        var xmlhttp = new XMLHttpRequest();
        xmlhttp.onreadystatechange = function() {
            if (this.readyState == 4 && this.status == 200) {
                document.getElementById("chart-container").innerHTML = this.responseText;
                resetPaginationDisplay(payload);
            }
        }

        xmlhttp.open("POST", "chart.php", true);
        xmlhttp.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        var params = "y=" + encodeURIComponent(payload.year) +
            "&p=" + currentPage +
            "&o=" + encodeURIComponent(payload.order) +
            "&tokens=" + encodeURIComponent(tokensJSON);
        xmlhttp.send(params);
    }

    function displayTimeRemaining() {
        const now = new Date();
        let nextReset = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), 0, 0, 0, 0));

        if (now.getTime() >= nextReset.getTime()) {
            nextReset.setUTCDate(nextReset.getUTCDate() + 1);
        }

        const timeRemaining = nextReset.getTime() - now.getTime();
        const hoursRemaining = Math.floor((timeRemaining / (1000 * 60 * 60)) % 24);
        const minutesRemaining = Math.floor((timeRemaining / (1000 * 60)) % 60);
        const secondsRemaining = Math.floor((timeRemaining / 1000) % 60);

        const hoursText = hoursRemaining === 1 ? 'hour' : 'hours';
        const minutesText = minutesRemaining === 1 ? 'minute' : 'minutes';
        const secondsText = secondsRemaining === 1 ? 'second' : 'seconds';

        const textElement = document.getElementById('updateText');
        if (textElement) {
            textElement.textContent = `${hoursRemaining} ${hoursText}, ${minutesRemaining} ${minutesText}, ${secondsRemaining} ${secondsText}`;
        }
    }

    function loadFilter(filterData) {
        currentPayload = JSON.parse(filterData);
        page = 1;
        window.setOmdbFilterPayload(currentPayload);
        updateChart(currentPayload, page);
    }

    function saveCurrentFilter() {
        window.openModal({
            title: "Save current filter",
            body: `
                <label for="filterName">Filter Name:</label>
                <input type="text" id="filterName" name="filterName" maxlength="50" placeholder="Enter filter name">

            `,
            footer: `
              <button type="button" onclick="closeModal()">No</button>
              <button type="button" onclick="saveFilter()">Yes</button>
            `,
        });
    }

    function saveFilter() {
        const filterNameInput = document.getElementById('filterName');
        const filterName = filterNameInput.value.trim();

        if (filterName.length < 3 || filterName.length > 50) {
            alert("Filter name must be between 3 and 50 characters.");
            return;
        }

        const payload = currentPayload || window.getOmdbFilterPayload();
        const filterData = JSON.stringify(payload);

        const xhr = new XMLHttpRequest();
        xhr.open("POST", "SaveFilter.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onreadystatechange = function() {
            if (xhr.readyState === XMLHttpRequest.DONE) {
                if (xhr.status === 200) {
                    closeModal();
                    location.reload();
                }
            }
        };
        xhr.send(`filter=${encodeURIComponent(filterData)}&name=${encodeURIComponent(filterName)}`);
    }

    function deleteFilter(filterId, filterName) {
        window.openModal({
            title: "Delete Filter",
            body: `
                <p>Are you sure you want to delete ${filterName}?</p>
            `,
            footer: `
              <button type="button" onclick="closeModal()">No</button>
              <button type="button" onclick="confirmDeleteFilter(${filterId})">Yes</button>
            `,
        });
    }

    function confirmDeleteFilter(filterId) {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "DeleteFilter.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onreadystatechange = function() {
            if (xhr.readyState === XMLHttpRequest.DONE) {
                if (xhr.status === 200) {
                    closeModal();
                    location.reload();
                }
            }
        };
        xhr.send(`id=${encodeURIComponent(filterId)}`);
    }

    function makeDefault(filterId) {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "SetFilterToDefault.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onreadystatechange = function() {
            if (xhr.readyState === XMLHttpRequest.DONE) {
                if (xhr.status === 200) {
                    location.reload();
                }
            }
        };
        xhr.send(`id=${encodeURIComponent(filterId)}`);
    }

    displayTimeRemaining();
    setInterval(displayTimeRemaining, 1000);
</script>

<?php require '../footer.php'; ?>
