<?php
// Compact pager and page-size selector, shown above and below the log table.
$total = (int)($totalRows ?? 0);
$page = (int)($currentPage ?? 1);
$lastPage = max(1, (int)($totalPages ?? 1));
$size = (int)($perPage ?? 50);
$from = $total ? ($page - 1) * $size + 1 : 0;
$to = min($page * $size, $total);
$pageUrl = fn($p) => '?' . htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $p])));

// First page, last page and two on each side of the current one
$numbers = array_unique(array_merge([1], range(max(1, $page - 2), max(1, min($lastPage, $page + 2))), [$lastPage]));
sort($numbers);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center" style="padding-right:3.5rem">
    <div class="my-1">Showing <?= $from ?> - <?= $to ?> of <?= $total ?> entries</div>
    <nav aria-label="Page navigation" class="my-1">
        <ul class="pagination justify-content-center m-0">
            <?php if ($page > 1): ?>
                <li class="page-item"><a class="page-link" href="<?= $pageUrl(1) ?>">&laquo; First</a></li>
                <li class="page-item"><a class="page-link" href="<?= $pageUrl($page - 1) ?>">&lsaquo; Prev</a></li>
            <?php endif; ?>
            <?php $previous = 0; foreach ($numbers as $i): ?>
                <?php if ($i - $previous > 1): ?>
                    <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                <?php endif; ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= $pageUrl($i) ?>"><?= $i ?></a></li>
            <?php $previous = $i; endforeach; ?>
            <?php if ($page < $lastPage): ?>
                <li class="page-item"><a class="page-link" href="<?= $pageUrl($page + 1) ?>">Next &rsaquo;</a></li>
                <li class="page-item"><a class="page-link" href="<?= $pageUrl($lastPage) ?>">Last &raquo;</a></li>
            <?php endif; ?>
        </ul>
    </nav>
    <div class="d-flex flex-wrap align-items-center">
    <div class="my-1 mr-3">
        Auto refresh:
        <select class="form-control form-control-sm d-inline-block w-auto auto-refresh-interval" aria-label="Auto refresh interval">
            <option value="10">10 s</option>
            <option value="30" selected>30 s</option>
            <option value="60">60 s</option>
        </select>
        <button type="button" class="btn btn-sm btn-danger auto-refresh-toggle">Stop</button>
        <small class="text-muted d-inline-block auto-refresh-status" style="min-width:5.5em"></small>
    </div>
    <label class="my-1 mb-0">Items per page:
        <select class="form-control form-control-sm d-inline-block w-auto" onchange="changePerPage(this.value)">
            <?php foreach ($perPageOptions ?? [25, 50, 75, 100] as $option): ?>
                <option value="<?= (int)$option ?>" <?= (int)$option === $size ? 'selected' : '' ?>><?= (int)$option ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    </div>
</div>
