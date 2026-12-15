document.querySelectorAll('.save-form').forEach(form => {
    const button = form.querySelector('.save-button');
    const action = form.elements.namedItem('action');
    const title = form.closest('.home-card')?.querySelector('h3');

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        try {
            const response = await fetch('favorite.php', {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (response.status === 401) {
                const returnTo = form.elements.namedItem('return_to').value;
                window.location.assign('login.php?return_to=' + encodeURIComponent(returnTo));
                return;
            }
            if (response.status !== 204) throw new Error('Save failed');

            const saved = action.value === 'save';
            action.value = saved ? 'unsave' : 'save';
            button.setAttribute('aria-pressed', String(saved));
            if (title) {
                const name = title.textContent.trim();
                button.setAttribute('aria-label', saved ? `Remove ${name} from saved homes` : `Save ${name}`);
            } else {
                button.textContent = saved ? '♥ Saved — remove from saved homes' : '♡ Save home';
            }
        } catch {
            window.alert('Could not update saved homes. Please try again.');
        } finally {
            button.disabled = false;
        }
    });
});
