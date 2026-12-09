<?php
/**
 * Jhang Elite Club — Admin layout footer.
 * Closes the containers opened in includes/admin_header.php.
 */
$clubName = settings_get('club_name', 'Jhang Elite Club');
?>
        </div>
    </main>
</div>
<footer class="admin-footer">
    <div class="container-fluid py-3">
        <span>&copy; 2026 <?= e($clubName) ?> — Admin Panel</span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="/assets/js/main.js"></script>
</body>
</html>
