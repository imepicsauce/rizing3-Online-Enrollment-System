</main>
</div>
<footer id="footer"><a href="../privacy.php">Privacy Notice</a> · <?= h($school['address']) ?> · Copyright <?= date('Y') ?> · Rizing University</footer>
<script>
// On phones the menu is one scrolling row: bring the current page's link into view.
if (matchMedia('(max-width: 800px)').matches) document.querySelector('nav.container [aria-current]')?.scrollIntoView({block: 'nearest', inline: 'center'});
</script>
</body>
</html>
