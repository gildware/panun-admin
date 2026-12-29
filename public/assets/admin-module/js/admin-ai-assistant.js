(function () {
    var root = document.getElementById('ai-assist');
    if (!root || root.dataset.ready === '1') return;
    root.dataset.ready = '1';

    var panel = document.getElementById('ai-assist-panel');
    var fab = document.getElementById('ai-assist-fab');
    var badge = document.getElementById('ai-assist-badge');
    var thread = document.getElementById('ai-assist-thread');
    var input = document.getElementById('ai-assist-input');
    var contextEl = document.getElementById('ai-assist-context');
    var issuesEl = document.getElementById('ai-assist-issues');
    var stepsEl = document.getElementById('ai-assist-steps');
    var hitsEl = document.getElementById('ai-assist-hits');
    var findInput = document.getElementById('ai-assist-find');
    var hello = document.getElementById('ai-assist-hello');
    var moodEl = document.getElementById('ai-assist-mood');
    var guide = document.getElementById('ai-assist-guide');
    var guideCursor = document.getElementById('ai-assist-guide-cursor');
    var guideLabel = document.getElementById('ai-assist-guide-label');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var routes = {
        messages: root.dataset.messages,
        chat: root.dataset.chat,
        reset: root.dataset.reset,
        findings: root.dataset.findings,
        find: root.dataset.find,
        context: root.dataset.context,
        snooze: root.dataset.snooze,
        dismiss: root.dataset.dismiss
    };
    var sending = false;
    var guiding = false;
    var hideTimer = null;
    var aimTimer = null;
    var guideGen = 0;
    var resumeTimer = null;
    var lastUserText = '';
    var userName = String(root.dataset.userName || '').trim();
    var robotHtml = '<span class="ai-bot ai-bot-full" aria-hidden="true">'
        + '<span class="ai-bot-antenna"><span class="ai-bot-orb"></span></span>'
        + '<span class="ai-bot-head"><span class="ai-bot-ear is-left"></span><span class="ai-bot-ear is-right"></span>'
        + '<span class="ai-bot-face"><span class="ai-bot-eye is-left"></span><span class="ai-bot-eye is-right"></span><span class="ai-bot-mouth"></span></span></span>'
        + '<span class="ai-bot-neck"></span><span class="ai-bot-torso"><span class="ai-bot-chest"></span></span>'
        + '<span class="ai-bot-arm is-left"></span><span class="ai-bot-arm is-right"></span>'
        + '<span class="ai-bot-leg is-left"></span><span class="ai-bot-leg is-right"></span></span>';

    function greetingLine() {
        return userName ? ('Hi ' + userName + '! I\'m Panun Bot.') : 'Hi! I\'m Panun Bot.';
    }

    function setMood(text) {
        if (moodEl) moodEl.textContent = text;
    }

    function setTalking(on) {
        fab.classList.toggle('is-talking', on);
        panel.classList.toggle('is-talking', on);
        if (guide) guide.classList.toggle('is-talking', on);
    }

    function setThinking(on) {
        panel.classList.toggle('is-thinking', on);
        setTalking(on);
        setMood(on ? 'Thinking…' : 'Ready to help');
    }

    function hideHello() {
        if (hello) hello.hidden = true;
        sessionStorage.setItem('ai_assist_hello', '1');
    }

    function showHello() {
        if (!hello || panel.classList.contains('is-open')) return;
        if (sessionStorage.getItem('ai_assist_hello') === '1') return;
        hello.hidden = false;
        fab.classList.add('is-waving');
        setTalking(true);
        setTimeout(function () {
            fab.classList.remove('is-waving');
            if (!sending) setTalking(false);
        }, 1600);
    }

    function typeText(el, text) {
        el.textContent = '';
        var i = 0;
        var timer = setInterval(function () {
            i += 1;
            el.textContent = text.slice(0, i);
            if (i >= text.length) clearInterval(timer);
        }, 28);
    }

    function showGreetingCard() {
        thread.innerHTML = '';
        var card = document.createElement('div');
        card.className = 'ai-assist-greet';
        card.innerHTML = robotHtml
            + '<h3></h3><p>Ask where a page is. I will walk you there and point with a cursor.</p>'
            + '<div class="ai-assist-chips">'
            + '<button type="button" data-assist-chip="Hi">Say hi</button>'
            + '<button type="button" data-assist-chip="Take me to leads">Take me to leads</button>'
            + '<button type="button" data-assist-chip="What should I do now?">What next?</button>'
            + '</div>';
        thread.appendChild(card);
        typeText(card.querySelector('h3'), greetingLine());
        var greetBot = card.querySelector('.ai-bot');
        if (greetBot) greetBot.classList.add('is-waving');
        setTalking(true);
        setTimeout(function () { if (!sending) setTalking(false); }, 1400);
        card.querySelectorAll('[data-assist-chip]').forEach(function (button) {
            button.addEventListener('click', function () {
                input.value = button.getAttribute('data-assist-chip') || '';
                send();
            });
        });
    }

    function pageContext() {
        var path = location.pathname.replace(/\/+$/, '');
        var entityType = '';
        var entityId = '';
        var lead = path.match(/\/admin\/lead\/(\d+)$/);
        var booking = path.match(/\/admin\/booking\/details\/([^/]+)$/);
        var customer = path.match(/\/admin\/customer\/detail\/([^/]+)$/);
        var provider = path.match(/\/admin\/provider\/(?:details|onboarding-details)\/([^/]+)$/);
        if (lead) {
            entityType = 'lead';
            entityId = lead[1];
        } else if (booking) {
            entityType = 'booking';
            entityId = booking[1];
        } else if (customer) {
            entityType = 'customer';
            entityId = customer[1];
        } else if (provider) {
            entityType = 'provider';
            entityId = provider[1];
        }
        return {
            url: location.href,
            route: '',
            entity_type: entityType,
            entity_id: entityId
        };
    }

    function setOpen(open) {
        panel.classList.toggle('is-open', open);
        fab.classList.toggle('is-open', open);
        localStorage.setItem('ai_assist_open', open ? '1' : '0');
        if (open) {
            hideHello();
            loadMessages();
            loadContext();
        } else {
            setThinking(false);
        }
    }

    function showTab(name) {
        panel.classList.toggle('is-chat', name === 'chat');
        root.querySelectorAll('[data-assist-tab]').forEach(function (button) {
            button.classList.toggle('is-on', button.dataset.assistTab === name);
        });
        root.querySelectorAll('[data-assist-pane]').forEach(function (pane) {
            pane.classList.toggle('is-on', pane.dataset.assistPane === name);
        });
        if (name === 'issues') loadFindings();
        if (name === 'steps') loadContext();
    }

    function escapeHtml(text) {
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function safeUrl(url) {
        try {
            var parsed = new URL(url, location.origin);
            if (parsed.origin !== location.origin) return '';
            if (!parsed.pathname.startsWith('/admin')) return '';
            return parsed.pathname + parsed.search + parsed.hash;
        } catch (e) {
            return '';
        }
    }

    function firstAdminLink(text) {
        var match = String(text || '').match(/\[[^\]]+\]\(([^)]+)\)/);
        if (!match) return '';
        return safeUrl(match[1]);
    }

    function firstAdminLinkLabel(text) {
        var match = String(text || '').match(/\[([^\]]+)\]\(([^)]+)\)/);
        if (!match) return '';
        return String(match[1] || '').replace(/\*\*/g, '').replace(/\s+/g, ' ').trim();
    }

    function takeMeLabel(text) {
        var name = firstAdminLinkLabel(text);
        if (!name) return 'Take me to this page';
        if (/^take me to\b/i.test(name)) return name;
        return 'Take me to ' + name;
    }

    function wantsGuide(text) {
        return /\b(where|take me|go to|open|find|show me|lead me|bring me)\b/i.test(String(text || ''));
    }

    function renderMarkdown(text) {
        var lines = String(text || '').replace(/\r\n/g, '\n').split('\n');
        var html = [];
        lines.forEach(function (line) {
            var trimmed = line.trim();
            if (!trimmed) return;
            var safe = escapeHtml(trimmed);
            safe = safe.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function (_, label, url) {
                var href = safeUrl(url.replace(/&amp;/g, '&'));
                return href ? '<a href="' + href + '" data-ai-guide="1" data-turbo="false">' + label + '</a>' : label;
            });
            safe = safe.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            var numbered = trimmed.match(/^\d+\.\s+/);
            var bullet = /^[-*]\s+/.test(trimmed);
            if (numbered || bullet) {
                html.push('<p>' + safe.replace(/^\d+\.\s+/, '').replace(/^[-*]\s+/, '') + '</p>');
            } else {
                html.push('<p>' + safe.replace(/^#{1,3}\s+/, '') + '</p>');
            }
        });
        return html.join('') || '<p></p>';
    }

    function addMessage(role, text) {
        var row = document.createElement('div');
        row.className = 'ai-assist-msg' + (role === 'user' ? ' is-user' : '');
        var bubble = document.createElement('div');
        bubble.className = 'ai-assist-bubble';
        if (role === 'user') bubble.textContent = text;
        else {
            bubble.innerHTML = renderMarkdown(text);
            var href = firstAdminLink(text);
            if (href) {
                var go = document.createElement('button');
                go.type = 'button';
                go.className = 'ai-assist-go';
                var destination = firstAdminLinkLabel(text) || 'this page';
                go.textContent = takeMeLabel(text);
                go.addEventListener('click', function () { guideTo(href, destination, lastUserText || destination); });
                bubble.appendChild(go);
            }
        }
        row.appendChild(bubble);
        thread.appendChild(row);
        thread.scrollTop = thread.scrollHeight;
    }

    function addThinking() {
        var row = document.createElement('div');
        row.className = 'ai-assist-msg';
        row.innerHTML = '<div class="ai-assist-bubble"><span class="ai-assist-thinking" aria-label="Thinking"><i></i><i></i><i></i></span></div>';
        thread.appendChild(row);
        thread.scrollTop = thread.scrollHeight;
        return row;
    }

    function setBadge(count) {
        count = Number(count || 0);
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.classList.toggle('is-on', count > 0);
        if (window.pkUpdateMyIssuesBadge) window.pkUpdateMyIssuesBadge(count);
    }

    async function getJson(url) {
        var response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        return response.json();
    }

    async function postJson(url, body) {
        var response = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body || {})
        });
        return response.json();
    }

    function placeGuide(x, y, label) {
        var cursorX = Math.max(8, Math.min(window.innerWidth - 36, x));
        var cursorY = Math.max(8, Math.min(window.innerHeight - 36, y));
        guideCursor.style.left = cursorX + 'px';
        guideCursor.style.top = cursorY + 'px';
        guideLabel.style.left = Math.max(8, Math.min(window.innerWidth - 230, cursorX + 28)) + 'px';
        guideLabel.style.top = Math.max(8, cursorY - 18) + 'px';
        guideLabel.textContent = label || 'This way';
    }

    function clearGuideTarget() {
        document.querySelectorAll('.ai-guide-target').forEach(function (node) {
            node.classList.remove('ai-guide-target');
        });
    }

    function hideGuide(reopenChat) {
        guiding = false;
        guideGen += 1;
        if (hideTimer) clearTimeout(hideTimer);
        if (aimTimer) clearTimeout(aimTimer);
        if (resumeTimer) clearTimeout(resumeTimer);
        hideTimer = null;
        aimTimer = null;
        resumeTimer = null;
        if (guide) guide.hidden = true;
        fab.classList.remove('is-guiding');
        clearGuideTarget();
        sessionStorage.removeItem('ai_assist_guide');
        setMood('Ready to help');
        var reopen = sessionStorage.getItem('ai_assist_reopen_chat');
        sessionStorage.removeItem('ai_assist_reopen_chat');
        if (reopenChat !== false && reopen === '1') {
            showTab('chat');
            setOpen(true);
        }
    }

    function isVisible(el) {
        if (!el || !el.getBoundingClientRect) return false;
        var rect = el.getBoundingClientRect();
        if (rect.width < 4 || rect.height < 4) return false;
        if (rect.bottom < 0 || rect.top > window.innerHeight) return false;
        var style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
    }

    function findNavTarget(url) {
        var parsed = new URL(url, location.origin);
        var path = parsed.pathname.replace(/\/+$/, '');
        var best = null;
        var bestScore = -1;
        document.querySelectorAll('a[href]').forEach(function (link) {
            try {
                if (link.closest('#ai-assist') || link.classList.contains('ai-fix-link')) return;
                var href = new URL(link.href, location.origin);
                if (href.pathname.replace(/\/+$/, '') !== path) return;
                if (!isVisible(link)) return;
                var score = 1;
                if (link.closest('header, nav, .navbar, .top-nav, .admin-top-nav')) score += 4;
                if (href.search === parsed.search) score += 2;
                if (score > bestScore) {
                    best = link;
                    bestScore = score;
                }
            } catch (e) {}
        });
        return best;
    }

    function firstVisible(selector) {
        var nodes = document.querySelectorAll(selector);
        for (var i = 0; i < nodes.length; i++) {
            if (isVisible(nodes[i]) && !nodes[i].closest('.modal, .offcanvas, #ai-assist')) return nodes[i];
        }
        return null;
    }

    function focusPlace(focus) {
        focus = String(focus || '').trim();
        if (!focus) return null;
        var applied = window.aiManagerApplyFocus ? window.aiManagerApplyFocus(focus) : null;
        if (isVisible(applied)) return applied;
        var highlighted = document.querySelector('.ai-focus-highlight');
        if (isVisible(highlighted)) return highlighted;
        var field = firstVisible('[data-ai-focus="' + focus + '"], #' + focus + ', [name="' + focus + '"]');
        return field;
    }

    function findPageTarget(url, focus) {
        var parsed = new URL(url, location.origin);
        var wanted = focus || parsed.searchParams.get('focus') || '';
        var place = focusPlace(wanted);
        if (place) return place;
        var highlighted = document.querySelector('.ai-focus-highlight');
        if (isVisible(highlighted)) return highlighted;
        return firstVisible('#admin-main .page-header-title, #admin-main h1, main h1, h1')
            || firstVisible('#admin-main h2, #admin-main .card-title')
            || findNavTarget(url)
            || firstVisible('#admin-main .card, #admin-main table')
            || document.getElementById('admin-main')
            || document.body;
    }

    function pointAtElement(el, label) {
        if (!el) return;
        clearGuideTarget();
        el.classList.add('ai-guide-target');
        el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
        function aim() {
            var rect = el.getBoundingClientRect();
            placeGuide(rect.left + Math.min(28, rect.width / 2), rect.top + Math.min(18, rect.height / 2), label);
            guideLabel.style.left = Math.max(8, Math.min(window.innerWidth - 230, rect.left)) + 'px';
            guideLabel.style.top = Math.max(8, rect.top - 34) + 'px';
        }
        aim();
        if (aimTimer) clearTimeout(aimTimer);
        aimTimer = setTimeout(aim, 360);
        setMood('Here it is');
    }

    function currentWorkspace() {
        var match = (document.body.className || '').match(/\bworkspace-(operations|hr|training|marketing|settings|accounts)\b/);
        return match ? match[1] : '';
    }

    function navigateTo(url) {
        var href = safeUrl(url);
        if (!href) return;
        if (typeof window.adminPartialNavLoad === 'function' && document.getElementById('admin-main')) {
            window.adminPartialNavLoad(href, { advance: true });
            return;
        }
        location.href = href;
    }

    function pathOf(url) {
        try {
            return new URL(url, location.origin).pathname.replace(/\/+$/, '');
        } catch (e) {
            return '';
        }
    }

    function onPath(url) {
        return pathOf(url) === location.pathname.replace(/\/+$/, '');
    }

    function saveJob(job) {
        if (!job.at) job.at = Date.now();
        sessionStorage.setItem('ai_assist_guide', JSON.stringify(job));
    }

    function revealFilter(field) {
        if (!field) return;
        var card = field.closest('.calls-filter-card');
        if (card && !card.classList.contains('is-open')) {
            var toggle = document.getElementById('calls-filter-toggle');
            if (toggle) toggle.click();
        }
    }

    function pointThen(el, label, next) {
        var gen = guideGen;
        if (el) pointAtElement(el, label);
        else placeGuide(window.innerWidth / 2, 90, label || 'This way');
        setTimeout(function () {
            if (gen !== guideGen) return;
            next();
        }, 850);
    }

    function queueResume() {
        if (resumeTimer) clearTimeout(resumeTimer);
        resumeTimer = setTimeout(function () {
            resumeTimer = null;
            resumeGuide();
        }, 40);
    }

    function samePage(url) {
        try {
            var parsed = new URL(url, location.origin);
            if (parsed.pathname.replace(/\/+$/, '') !== location.pathname.replace(/\/+$/, '')) return false;
            var current = new URLSearchParams(location.search);
            var wanted = parsed.searchParams;
            var matched = true;
            wanted.forEach(function (value, key) {
                if (current.get(key) !== value) matched = false;
            });
            return matched;
        } catch (e) {
            return false;
        }
    }

    function navigateOnce(job, url) {
        var href = safeUrl(url);
        if (!href) return;
        if (samePage(href) || (onPath(href) && !new URL(href, location.origin).search)) {
            return;
        }
        job.navTries = Number(job.navTries || 0) + 1;
        saveJob(job);
        if (job.navTries > 4) {
            finishGuide(job);
            return;
        }
        navigateTo(href);
    }

    function arrivedAt(job) {
        if (samePage(job.url)) return true;
        if (job.focus && onPath(job.url)) return true;
        return location.pathname.replace(/\/+$/, '') === pathOf(job.url) && !job.focus;
    }

    function finishGuide(job) {
        var tries = 0;
        function attempt() {
            tries += 1;
            var ready = document.getElementById('admin-main') || document.body;
            if (!ready && tries < 12) {
                setTimeout(attempt, 180);
                return;
            }
            var onRecord = arrivedAt(job) || location.pathname.replace(/\/+$/, '') === pathOf(job.url);
            var target = onRecord ? findPageTarget(job.url, job.focus || '') : findNavTarget(job.url);
            if (job.focus && onRecord && !focusPlace(job.focus) && tries < 16) {
                setTimeout(attempt, 180);
                return;
            }
            if (!target && tries < 12) {
                setTimeout(attempt, 180);
                return;
            }
            pointAtElement(target || document.body, job.label || 'Here');
            if (hideTimer) clearTimeout(hideTimer);
            hideTimer = setTimeout(hideGuide, job.focus ? 8000 : 6500);
        }
        setTimeout(attempt, 280);
    }

    function beginGuide(job) {
        if (guiding) hideGuide(false);
        guiding = true;
        hideHello();
        sessionStorage.setItem('ai_assist_reopen_chat', job.reopenChat === false ? '0' : '1');
        setOpen(false);
        fab.classList.add('is-guiding');
        guide.hidden = false;
        setMood('Follow me');
        placeGuide(window.innerWidth - 70, window.innerHeight - 120, 'Follow me');
        saveJob(job);
        var gen = guideGen;
        setTimeout(function () {
            if (gen !== guideGen) return;
            runGuide(job);
        }, 280);
    }

    function startGuide(url, label, meta) {
        var href = safeUrl(url);
        if (!href) return;
        meta = meta || {};
        var actions = Array.isArray(meta.actions) ? meta.actions.slice() : [];
        if (!actions.length && meta.workspace) {
            actions.push({ type: 'workspace', key: meta.workspace, label: meta.workspace, url: href });
        }
        beginGuide({
            url: href,
            label: label || meta.title || 'This way',
            workspace: meta.workspace || '',
            actions: actions,
            focus: meta.focus || '',
            reopenChat: meta.reopenChat !== false,
            step: 0,
            at: Date.now(),
            navTries: 0
        });
    }

    async function guideTo(url, label, hint) {
        var href = safeUrl(url);
        if (!href) return;
        var meta = null;
        try {
            var data = await getJson(routes.find + '?q=' + encodeURIComponent(hint || label || href));
            var pages = data.pages || [];
            meta = pages.find(function (page) { return safeUrl(page.url || '') === href; }) || null;
            if (!meta) {
                meta = pages.find(function (page) {
                    return pathOf(safeUrl(page.url || '')) === pathOf(href);
                }) || null;
            }
            if (meta && safeUrl(meta.url || '')) href = safeUrl(meta.url);
        } catch (e) {}
        startGuide(href, (meta && meta.title) || label || 'This way', meta || {});
    }

    function runGuide(job) {
        if (!job || !job.url) return;
        var actions = job.actions || [];
        var step = actions[Number(job.step || 0)];
        if (!step) {
            if (!(job.focus ? onPath(job.url) : samePage(job.url))) {
                navigateOnce(job, job.url);
                return;
            }
            finishGuide(job);
            return;
        }

        if (step.type === 'workspace') {
            if (!step.key || currentWorkspace() === step.key) {
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                runGuide(job);
                return;
            }
            var switcher = document.querySelector('.workspace-switch-btn');
            pointThen(switcher, step.label || 'Workspace', function () {
                saveJob(job);
                navigateOnce(job, step.url || job.url);
            });
            return;
        }

        if (step.type === 'open') {
            var openUrl = safeUrl(step.url || job.url);
            if (openUrl && (job.focus ? onPath(job.url) : onPath(openUrl))) {
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                runGuide(job);
                return;
            }
            pointThen(findNavTarget(openUrl || job.url), step.label || 'Open', function () {
                saveJob(job);
                navigateOnce(job, openUrl || job.url);
            });
            return;
        }

        if (step.type === 'click') {
            var tab = step.selector ? document.querySelector(step.selector) : null;
            if (samePage(job.url)) {
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                runGuide(job);
                return;
            }
            pointThen(tab || findNavTarget(job.url), step.label || 'This way', function () {
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                navigateOnce(job, job.url);
            });
            return;
        }

        if (step.type === 'filter') {
            var field = step.selector ? document.querySelector(step.selector) : null;
            if (field && String(field.value) === String(step.value) && samePage(job.url)) {
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                runGuide(job);
                return;
            }
            if (!field) {
                if (samePage(job.url) || job.filterTried) {
                    job.step = Number(job.step || 0) + 1;
                    saveJob(job);
                    runGuide(job);
                    return;
                }
                job.filterTried = true;
                saveJob(job);
                navigateOnce(job, job.url);
                return;
            }
            revealFilter(field);
            pointThen(field, step.label || 'Filter', function () {
                field.value = step.value;
                job.step = Number(job.step || 0) + 1;
                saveJob(job);
                navigateOnce(job, job.url);
            });
            return;
        }

        job.step = Number(job.step || 0) + 1;
        saveJob(job);
        runGuide(job);
    }

    function resumeGuide() {
        var raw = sessionStorage.getItem('ai_assist_guide');
        if (!raw) return;
        try {
            var job = JSON.parse(raw);
            if (!job || !job.url || Date.now() - Number(job.at || 0) > 60000) {
                sessionStorage.removeItem('ai_assist_guide');
                return;
            }
            guideGen += 1;
            guiding = true;
            fab.classList.add('is-guiding');
            guide.hidden = false;
            placeGuide(window.innerWidth / 2, 100, 'This way');
            runGuide(job);
        } catch (e) {
            sessionStorage.removeItem('ai_assist_guide');
        }
    }

    async function loadMessages() {
        var data = await getJson(routes.messages);
        thread.innerHTML = '';
        (data.messages || []).forEach(function (message) {
            addMessage(message.role, message.text);
        });
        if (!(data.messages || []).length) {
            showGreetingCard();
        }
    }

    async function loadFindings() {
        var data = await getJson(routes.findings);
        setBadge(data.count);
        var issues = data.issues || [];
        if (!issues.length) {
            issuesEl.innerHTML = '<p class="ai-assist-empty">No open issues for you.</p>';
            return;
        }
        issuesEl.innerHTML = issues.map(function (issue) {
            return renderIssue(issue);
        }).join('');
        bindIssueActions(issuesEl);
    }

    function findingUrl(template, id) {
        return String(template || '').replace('__ID__', encodeURIComponent(id || ''));
    }

    function fixLink(href, focus, workspace, actions, label) {
        return '<a class="ai-fix-link ai-assist-btn ai-assist-btn-fix" href="' + href + '" data-ai-fix="' + escapeHtml(focus || '') + '" data-ai-guide="1" data-turbo="false" data-ai-workspace="' + escapeHtml(workspace || '') + '" data-ai-actions="' + escapeHtml(JSON.stringify(actions || [])) + '" data-ai-label="' + escapeHtml(label || 'Fix') + '">Fix</a>';
    }

    function startFixGuide(link) {
        var href = safeUrl(link.getAttribute('href') || '');
        if (!href) return;
        var actions = [];
        try { actions = JSON.parse(link.getAttribute('data-ai-actions') || '[]'); } catch (e) { actions = []; }
        var label = (link.getAttribute('data-ai-label') || '').trim() || 'Fix here';
        startGuide(href, label, {
            title: label,
            workspace: link.getAttribute('data-ai-workspace') || '',
            actions: actions,
            focus: link.getAttribute('data-ai-fix') || '',
            reopenChat: false
        });
    }

    function renderIssue(issue) {
        var steps = (issue.steps || []).map(function (step) { return '<li>' + escapeHtml(step) + '</li>'; }).join('');
        var href = safeUrl(issue.url || '');
        var actions = href ? fixLink(href, issue.focus || '', issue.workspace || '', issue.actions || [], issue.title || 'Fix') : '';
        if (issue.can_act && issue.id) {
            actions += '<button type="button" class="ai-assist-btn ai-assist-btn-snooze" data-ai-snooze="' + escapeHtml(issue.id) + '">Snooze 1h</button>'
                + '<button type="button" class="ai-assist-btn ai-assist-btn-dismiss" data-ai-dismiss="' + escapeHtml(issue.id) + '">Dismiss</button>';
        }
        return '<div class="ai-assist-issue"><strong>' + escapeHtml(issue.title || '') + '</strong>'
            + '<p>' + escapeHtml(issue.problem || '') + '</p>'
            + (steps ? '<ol>' + steps + '</ol>' : '')
            + (actions ? '<div class="ai-assist-issue-actions">' + actions + '</div>' : '')
            + '</div>';
    }

    function bindIssueActions(container) {
        container.querySelectorAll('[data-ai-snooze]').forEach(function (button) {
            button.addEventListener('click', async function () {
                var data = await postJson(findingUrl(routes.snooze, button.dataset.aiSnooze), { preset: 'hour' });
                if (data.ok) {
                    if (window.aiAssistSetCount) window.aiAssistSetCount(data.count);
                    loadFindings();
                    loadContext();
                }
            });
        });
        container.querySelectorAll('[data-ai-dismiss]').forEach(function (button) {
            button.addEventListener('click', async function () {
                var reason = window.aiManagerAskDismissReason
                    ? await window.aiManagerAskDismissReason()
                    : null;
                if (!reason || String(reason).trim().length < 3) return;
                var data = await postJson(findingUrl(routes.dismiss, button.dataset.aiDismiss), { reason: String(reason).trim() });
                if (data.ok) {
                    if (window.aiAssistSetCount) window.aiAssistSetCount(data.count);
                    loadFindings();
                    loadContext();
                }
            });
        });
    }

    async function loadContext() {
        var page = pageContext();
        var query = new URLSearchParams(page).toString();
        var data = await getJson(routes.context + '?' + query);
        setBadge(data.open_count);
        contextEl.textContent = data.page && data.page.title ? data.page.title : 'Admin page';
        var steps = data.next && data.next.steps ? data.next.steps : [];
        var recordIssues = data.record_issues || [];
        var html = '';
        if (recordIssues.length) {
            html += '<p class="ai-assist-empty">Issues on this record</p>';
            html += recordIssues.map(function (issue) { return renderIssue(issue); }).join('');
        }
        if (!steps.length) {
            var empty = page.entity_type === 'lead' || page.entity_type === 'booking'
                ? ((data.next && data.next.message) || 'No next steps for this record.')
                : (recordIssues.length ? '' : 'Open a lead or booking to see the next steps.');
            if (empty) html += '<p class="ai-assist-empty">' + escapeHtml(empty) + '</p>';
            stepsEl.innerHTML = html || '<p class="ai-assist-empty">Open a lead or booking to see the next steps.</p>';
            bindIssueActions(stepsEl);
            return;
        }
        html += steps.map(function (step) {
            var href = safeUrl(step.fix_url || '');
            var pending = step.status === 'pending' || step.status === 'current';
            var fix = pending && href
                ? fixLink(href, step.focus || '', step.workspace || '', step.actions || [], step.label || 'Fix')
                : '';
            return '<div class="ai-assist-step"><strong>' + escapeHtml(step.label || '') + '</strong>'
                + '<p>' + escapeHtml(step.status || '') + (step.detail ? ' · ' + escapeHtml(step.detail) : '') + '</p>'
                + fix + '</div>';
        }).join('');
        stepsEl.innerHTML = html;
        bindIssueActions(stepsEl);
    }

    async function send() {
        var text = (input.value || '').trim();
        if (!text || sending) return;
        lastUserText = text;
        sending = true;
        if (thread.querySelector('.ai-assist-greet') || thread.querySelector('.ai-assist-empty')) thread.innerHTML = '';
        addMessage('user', text);
        input.value = '';
        var pending = addThinking();
        setThinking(true);
        try {
            var data = await postJson(routes.chat, { message: text, page: pageContext() });
            pending.remove();
            var reply = data.ok ? (data.reply || '') : (data.error || 'The assistant could not answer.');
            addMessage('assistant', reply);
            var href = data.ok ? firstAdminLink(reply) : '';
            if (href && wantsGuide(text)) {
                setTimeout(function () { guideTo(href, 'This way', text); }, 700);
            }
        } catch (e) {
            pending.remove();
            addMessage('assistant', 'The assistant could not answer.');
        }
        sending = false;
        setThinking(false);
    }

    fab.addEventListener('click', function () {
        if (guiding) hideGuide(false);
        setOpen(!panel.classList.contains('is-open'));
    });
    document.getElementById('ai-assist-close').addEventListener('click', function () {
        setOpen(false);
    });
    var helloClose = document.getElementById('ai-assist-hello-close');
    if (helloClose) {
        helloClose.addEventListener('click', function (event) {
            event.stopPropagation();
            hideHello();
        });
    }
    if (hello) {
        hello.addEventListener('click', function () {
            setOpen(true);
        });
    }
    root.querySelectorAll('[data-assist-tab]').forEach(function (button) {
        button.addEventListener('click', function () { showTab(button.dataset.assistTab); });
    });
    document.getElementById('ai-assist-send').addEventListener('click', send);
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            send();
        }
    });
    document.getElementById('ai-assist-reset').addEventListener('click', async function () {
        await postJson(routes.reset, {});
        loadMessages();
    });
    document.addEventListener('click', function (event) {
        var link = event.target.closest('#ai-assist a[data-ai-guide], #ai-assist a.ai-assist-hit, #ai-assist a.ai-fix-link');
        if (!link) return;
        var href = safeUrl(link.getAttribute('href') || '');
        if (!href) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.stopImmediatePropagation) event.stopImmediatePropagation();
        if (link.classList.contains('ai-fix-link')) {
            startFixGuide(link);
            return;
        }
        var title = link.querySelector('strong');
        var label = ((title && title.textContent) || link.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 42);
        if (!link.hasAttribute('data-ai-actions')) {
            guideTo(href, label || 'This way', label || lastUserText || href);
            return;
        }
        var actions = [];
        try { actions = JSON.parse(link.getAttribute('data-ai-actions') || '[]'); } catch (e) { actions = []; }
        startGuide(href, label || 'This way', {
            title: label,
            workspace: link.getAttribute('data-ai-workspace') || '',
            actions: actions
        });
    }, true);
    var findTimer = null;
    findInput.addEventListener('input', function () {
        clearTimeout(findTimer);
        findTimer = setTimeout(async function () {
            var q = findInput.value.trim();
            if (!q) {
                hitsEl.innerHTML = '';
                return;
            }
            var data = await getJson(routes.find + '?q=' + encodeURIComponent(q));
            var pages = data.pages || [];
            hitsEl.innerHTML = pages.length ? pages.map(function (page) {
                var href = safeUrl(page.url || '');
                return href ? '<a class="ai-assist-hit" href="' + href + '" data-ai-guide="1" data-turbo="false" data-ai-workspace="' + escapeHtml(page.workspace || '') + '" data-ai-actions="' + escapeHtml(JSON.stringify(page.actions || [])) + '"><strong>' + escapeHtml(page.title || '') + '</strong><span>' + escapeHtml(page.description || '') + '</span></a>' : '';
            }).join('') : '<p class="ai-assist-empty">No page you can open matches that.</p>';
        }, 200);
    });
    document.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'j') {
            event.preventDefault();
            setOpen(!panel.classList.contains('is-open'));
        }
        if (event.key === 'Escape' && guiding) hideGuide();
    });
    function onPageReady() {
        loadContext();
        if (sessionStorage.getItem('ai_assist_guide')) queueResume();
        else if (sessionStorage.getItem('ai_assist_reopen_chat') === '1') {
            sessionStorage.removeItem('ai_assist_reopen_chat');
            showTab('chat');
            setOpen(true);
        } else if (sessionStorage.getItem('ai_assist_reopen_chat') === '0') {
            sessionStorage.removeItem('ai_assist_reopen_chat');
        }
    }
    document.addEventListener('turbo:load', onPageReady);
    document.addEventListener('turbo:frame-load', onPageReady);
    document.addEventListener('admin:page-loaded', onPageReady);

    window.aiAssistSetCount = setBadge;
    window.aiAssistGuideTo = function (url, label, meta) {
        if (meta) startGuide(url, label, meta);
        else guideTo(url, label, label);
    };
    loadFindings();
    if (sessionStorage.getItem('ai_assist_guide')) queueResume();
    else if (sessionStorage.getItem('ai_assist_reopen_chat') === '1') {
        sessionStorage.removeItem('ai_assist_reopen_chat');
        showTab('chat');
        setOpen(true);
    } else {
        sessionStorage.removeItem('ai_assist_reopen_chat');
        if (localStorage.getItem('ai_assist_open') === '1') setOpen(true);
        else setTimeout(showHello, 900);
    }
})();
