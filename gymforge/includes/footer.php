<?php
declare(strict_types=1);
$extraScripts = $extraScripts ?? '';
?>
    </main>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script src="<?= e(url('assets/js/muscle-map.js')) ?>"></script>
<?= $extraScripts ?>
</body>
</html>
