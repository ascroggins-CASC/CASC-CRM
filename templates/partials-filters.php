<div class="list-toolbar">
    <div class="search-field"><label class="sr-only" for="record-search">Search <?= e($title) ?></label><input type="search" id="record-search" placeholder="<?= e($searchPlaceholder ?? 'Search names, programs, or details…') ?>" data-record-search></div>
    <div class="filter-field"><label class="sr-only" for="record-status">Filter by <?= e($filterLabel ?? 'status') ?></label><select id="record-status" data-record-filter><option value="">All <?= e($filterLabel ?? 'statuses') ?></option><?php foreach ($filterOptions as $option): ?><option value="<?= e($option) ?>"><?= e($option) ?></option><?php endforeach; ?></select></div>
    <span class="muted small" data-result-count role="status"></span>
</div>
<noscript><p class="notice">All sample records are shown. Enable JavaScript to search and filter.</p></noscript>
