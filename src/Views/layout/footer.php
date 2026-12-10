<?php if ($auth->isLoggedIn()): ?>
                <footer class="app-footer">
                    <img src="/images/uptime-logo.png" alt="" width="16" height="16">
                    <span><?= e($config['app']['name']) ?> · Built by <a href="https://jointlystudios.com/" target="_blank" rel="noopener">Jointly Studios</a></span>
                </footer>
            </div>
        </main>
    </div>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<script src="<?= asset('assets/app.js') ?>" defer></script>
</body>
</html>
