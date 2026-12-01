</main>
</div>
<footer id="footer"><a href="../privacy.php">Privacy Notice</a> · <?= h($school['address']) ?> · Copyright <?= date('Y') ?> · Rizing University</footer>
<script>
// On phones the menu is one scrolling row: bring the current page's link into view.
if (matchMedia('(max-width: 800px)').matches) document.querySelector('nav.container [aria-current]')?.scrollIntoView({block: 'nearest', inline: 'center'});
// Label each cell with its column heading so data tables can show as cards on phones.
document.querySelectorAll('main table:not(.subject-picker)').forEach(table => {
    const heads = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
    if (!heads.length || table.closest('.assignment-sheet')) { return; }
    table.classList.add('cards');
    const label = () => table.querySelectorAll('tbody tr').forEach(row => {
        [...row.children].forEach((cell, i) => { if (!cell.hasAttribute('data-label')) { cell.dataset.label = cell.colSpan > 1 ? '' : (heads[i] || ''); } });
    });
    label();
    new MutationObserver(label).observe(table, {childList: true, subtree: true});   // the directory tables repaginate
});
</script>
</body>
</html>
