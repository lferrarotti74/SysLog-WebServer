// Loading state management
function showLoading(button) {
    if (button) {
        button.disabled = true;
        const originalText = button.innerHTML;
        button.dataset.originalText = originalText;
        button.innerHTML = '<span style="display: inline-flex; align-items: center; gap: 5px;"><span class="spinner">⟳</span>Processing...</span>';
        
        const spinner = button.querySelector('.spinner');
        if (spinner) {
            spinner.style.animation = 'spin 1s linear infinite';
        }
    }
}

// Cleanup confirmation
function confirmCleanup() {
    const select = document.getElementById('cleanup_action');
    const selectedOption = select.options[select.selectedIndex];

    if (!selectedOption.value) {
        alert('Please select a cleanup option.');
        return false;
    }

    let message = '';
    let isDestructive = false;
    
    switch(selectedOption.value) {
        case 'all':
            message = '🚨 DANGER: This will delete ALL log entries permanently!\n\nThis action cannot be undone and will remove all historical data.\n\nAre you absolutely sure you want to proceed?';
            isDestructive = true;
            break;
        case 'duplicates':
            message = 'This will remove duplicate log entries, keeping only the most recent copy of each.\n\nContinue?';
            break;
        case 'debug':
            message = 'This will remove all debug-level messages (severity 7).\n\nContinue?';
            break;
        default:
            message = `This will delete all entries ${selectedOption.text.toLowerCase()}.\n\nThis action cannot be undone. Continue?`;
            isDestructive = true;
    }

    if (isDestructive) {
        if (!confirm(message)) return false;
        if (!confirm('Last chance: Are you really sure you want to delete these log entries?')) return false;
    } else if (!confirm(message)) {
        return false;
    }

    const form = select.closest('form');
    const submitButton = form.querySelector('button[type="submit"]');
    if (submitButton) {
        showLoading(submitButton);
    }
    return true;
}

// Sort toggle
function toggleSort() {
    try {
        const currentUrl = new URL(window.location);
        const currentSort = currentUrl.searchParams.get('sort') || 'desc';
        const newSort = currentSort === 'desc' ? 'asc' : 'desc';
        
        currentUrl.searchParams.set('sort', newSort);
        currentUrl.searchParams.set('page', '1');
        window.location.href = currentUrl.toString();
    } catch (error) {
        console.warn('URL API failed, using the fallback', error);
        const params = new URLSearchParams(window.location.search);
        const currentSort = params.get('sort') || 'desc';
        const newSort = currentSort === 'desc' ? 'asc' : 'desc';
        
        params.set('sort', newSort);
        params.set('page', '1');
        window.location.href = window.location.pathname + '?' + params.toString();
    }
}

// Per-page change
function changePerPage(newPerPage) {
    const selector = document.getElementById('per-page-select');
    if (selector) {
        selector.style.opacity = '0.5';
        selector.disabled = true;
    }

    try {
        const currentUrl = new URL(window.location);
        currentUrl.searchParams.set('per_page', newPerPage);
        currentUrl.searchParams.set('page', '1');
        window.location.href = currentUrl.toString();
    } catch (error) {
        console.warn('URL API failed, using the fallback', error);
        const params = new URLSearchParams(window.location.search);
        params.set('per_page', newPerPage);
        params.set('page', '1');
        window.location.href = window.location.pathname + '?' + params.toString();
    }
}

// Reset search
function resetSearch() {
    if (!confirm('This will clear all search filters and return to the default view. Continue?')) {
        return;
    }
    
    try {
        const newUrl = new URL(window.location.origin + window.location.pathname);
        window.location.href = newUrl.toString();
    } catch (error) {
        console.warn('URL API failed, using the fallback', error);
        window.location.href = window.location.pathname;
    }
}

// Scroll handling
let scrollTimeout;
function handleScroll() {
    const backToTopBtn = document.querySelector('.back-to-top');
    const goToBottomBtn = document.querySelector('.go-to-bottom');
    
    if (!backToTopBtn || !goToBottomBtn) return;
    
    const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
    const windowHeight = window.innerHeight;
    const documentHeight = document.documentElement.scrollHeight;

    if (scrollTop > 300) {
        backToTopBtn.classList.add('visible');
    } else {
        backToTopBtn.classList.remove('visible');
    }

    if (scrollTop + windowHeight < documentHeight - 300) {
        goToBottomBtn.classList.add('visible');
    } else {
        goToBottomBtn.classList.remove('visible');
    }
}

// Scroll event listener
window.addEventListener('scroll', function() {
    if (scrollTimeout) {
        clearTimeout(scrollTimeout);
    }
    scrollTimeout = setTimeout(handleScroll, 16);
});

// Smooth scroll functions
function scrollToTop() {
    if ('scrollBehavior' in document.documentElement.style) {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    } else {
        let currentPosition = window.pageYOffset;
        const scroll = function() {
            currentPosition = currentPosition - currentPosition / 8;
            if (currentPosition < 1) {
                window.scrollTo(0, 0);
            } else {
                window.scrollTo(0, currentPosition);
                requestAnimationFrame(scroll);
            }
        };
        scroll();
    }
}

// Add your custom JavaScript here

document.addEventListener('DOMContentLoaded', function() {
    const scrollToTopBtn = document.getElementById('scrollToTopBtn');
    const scrollToBottomBtn = document.getElementById('scrollToBottomBtn');

    if (scrollToTopBtn) {
        scrollToTopBtn.addEventListener('click', function() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    if (scrollToBottomBtn) {
        scrollToBottomBtn.addEventListener('click', function() {
            window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
        });
    }
});

function scrollToBottom() {
    if ('scrollBehavior' in document.documentElement.style) {
        window.scrollTo({
            top: document.documentElement.scrollHeight,
            behavior: 'smooth'
        });
    } else {
        let currentPosition = window.pageYOffset;
        const targetPosition = document.documentElement.scrollHeight;
        const distance = targetPosition - currentPosition;
        const scroll = function() {
            currentPosition = currentPosition + (distance / 8);
            if (Math.abs(targetPosition - currentPosition) < 1) {
                window.scrollTo(0, targetPosition);
            } else {
                window.scrollTo(0, currentPosition);
                requestAnimationFrame(scroll);
            }
        };
        scroll();
    }
}
// Auto refresh of the log view; the controls above and below the table stay in sync
document.addEventListener('DOMContentLoaded', function() {
    const selects = document.querySelectorAll('.auto-refresh-interval');
    if (!selects.length) return;
    const buttons = document.querySelectorAll('.auto-refresh-toggle');
    const labels = document.querySelectorAll('.auto-refresh-status');

    let interval = Number(localStorage.getItem('autoRefreshInterval'));
    if (![10, 30, 60].includes(interval)) interval = 30;
    let running = localStorage.getItem('autoRefreshStopped') !== '1';
    let remaining = interval;

    // Only the first page refreshes, and only for 10 minutes after the last manual action
    const MAX_RUN_MS = 10 * 60 * 1000;
    const onFirstPage = Number(new URLSearchParams(window.location.search).get('page') || 1) <= 1;
    let timedOut = false;

    // Keep the scroll position across a refresh
    const scroll = sessionStorage.getItem('autoRefreshScroll');
    if (scroll !== null) {
        sessionStorage.removeItem('autoRefreshScroll');
        window.scrollTo(0, Number(scroll));
    }
    // A load that was not an auto refresh counts as a manual action
    let deadline = Number(sessionStorage.getItem('autoRefreshDeadline'));
    if (scroll === null || !deadline) restartDeadline();

    function restartDeadline() {
        deadline = Date.now() + MAX_RUN_MS;
        timedOut = false;
        sessionStorage.setItem('autoRefreshDeadline', deadline);
    }

    // Do not reload while someone is using a form field or has unsent changes
    function userIsBusy() {
        if (document.activeElement?.matches('input, textarea, select')) return true;
        return Array.from(document.querySelectorAll('form input, form select')).some(function(field) {
            if (field.tagName === 'SELECT') {
                const initial = Math.max(0, Array.from(field.options).findIndex(o => o.defaultSelected));
                return field.selectedIndex !== initial;
            }
            return field.value !== field.defaultValue;
        });
    }

    function statusText() {
        if (!onFirstPage) return 'page 1 only';
        if (!running) return 'stopped';
        if (timedOut) return 'timed out';
        return userIsBusy() ? 'paused' : 'in ' + remaining + ' s';
    }

    function render() {
        selects.forEach(s => s.value = String(interval));
        const active = running && !timedOut && onFirstPage;
        selects.forEach(s => s.disabled = !onFirstPage);
        buttons.forEach(function(b) {
            b.disabled = !onFirstPage;
            b.textContent = active ? 'Stop' : 'Start';
            b.classList.toggle('btn-danger', active);
            b.classList.toggle('btn-success', !active);
        });
        const text = statusText();
        labels.forEach(l => l.textContent = text);
    }

    selects.forEach(s => s.addEventListener('change', function() {
        interval = remaining = Number(s.value);
        localStorage.setItem('autoRefreshInterval', interval);
        restartDeadline();
        s.blur();
        render();
    }));

    buttons.forEach(b => b.addEventListener('click', function() {
        running = timedOut || !running;
        restartDeadline();
        remaining = interval;
        localStorage.setItem('autoRefreshStopped', running ? '0' : '1');
        render();
    }));

    setInterval(function() {
        if (Date.now() >= deadline) timedOut = true;
        if (running && !timedOut && onFirstPage && !userIsBusy() && !document.hidden && --remaining <= 0) {
            remaining = interval;
            sessionStorage.setItem('autoRefreshScroll', window.scrollY);
            // A plain GET, so a submitted cleanup form is never sent again
            window.location.replace(window.location.href.split('#')[0]);
        }
        render();
    }, 1000);

    render();
});
