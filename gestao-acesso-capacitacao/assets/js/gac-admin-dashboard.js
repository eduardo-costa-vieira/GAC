/* global jQuery */
(function ($) {
    'use strict';

    function safeGet(id) {
        return document.getElementById(id);
    }

    function getUrlParam(name) {
        try {
            return (new URL(window.location.href)).searchParams.get(name);
        } catch (e) {
            return null;
        }
    }

    function setUrlParam(name, value) {
        try {
            const url = new URL(window.location.href);
            if (value === null || value === undefined) {
                url.searchParams.delete(name);
            } else {
                url.searchParams.set(name, value);
            }
            window.history.replaceState({}, '', url.toString());
        } catch (e) { /* noop */ }
    }

    function prefillDateTime() {
        const dateInput = safeGet('dataFeedback');
        if (!dateInput) return;

        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const hour = String(now.getHours()).padStart(2, '0');
        const minute = String(now.getMinutes()).padStart(2, '0');

        dateInput.value = `${year}-${month}-${day}T${hour}:${minute}`;`;
    }

    function getInitialTabId() {
        const urlTab = getUrlParam('gac_admin_tab') || getUrlParam('gac_tab'); // legacy
        if (urlTab) return urlTab;

        try {
            const saved = localStorage.getItem('gac_admin_tab');
            if (saved) return saved;
        } catch (e) { /* noop */ }

        return 'tabCadastroProfissionais';
    }

    function persistTab(tabId) {
        try { localStorage.setItem('gac_admin_tab', tabId); } catch (e) { /* noop */ }
        setUrlParam('gac_admin_tab', tabId);
    }

    function switchTab(tabId) {
        const allButtons = document.querySelectorAll('.tab-button');
        const allContents = document.querySelectorAll('.tab-pane');

        if (!safeGet(tabId)) {
            tabId = 'tabCadastroProfissionais';
        }

        allButtons.forEach(function (btn) {
            btn.classList.remove('active');
            if (btn.dataset && btn.dataset.tab === tabId) {
                btn.classList.add('active');
            }
        });

        allContents.forEach(function (content) {
            // guarda display original para não quebrar layouts (flex/inline-block etc.)
            if (!content.dataset.gacDisplay) {
                const cs = window.getComputedStyle(content);
                content.dataset.gacDisplay = cs && cs.display !== 'none' ? cs.display : 'block';
            }
            content.style.display = (content.id === tabId) ? (content.dataset.gacDisplay || 'block') : 'none';
            if (content.id === tabId) { content.classList.add('active'); } else { content.classList.remove('active'); }
        });

        persistTab(tabId);
        controlEmptyStates();
    }

    function controlEmptyStates() {
        const tecList  = safeGet('tec-list');
        const tecEmpty = safeGet('tec-empty');
        if (tecList && tecEmpty) {
            const hasProf = tecList.querySelectorAll('tr').length > 1;
            tecList.style.display = hasProf ? 'block' : 'none';
            tecEmpty.style.display = hasProf ? 'none' : 'block';
        }

        const niveisList  = safeGet('niveis-list');
        const niveisEmpty = safeGet('niveis-empty');
        if (niveisList && niveisEmpty) {
            const hasNiveis = niveisList.querySelectorAll('tr').length > 1;
            niveisList.style.display = hasNiveis ? 'block' : 'none';
            niveisEmpty.style.display = hasNiveis ? 'none' : 'block';
        }

        const globalList  = safeGet('global-feedbacks-list');
        const globalEmpty = safeGet('global-feedbacks-empty');
        if (globalList && globalEmpty) {
            const hasGlobal = globalList.querySelectorAll('tr').length > 1;
            globalList.style.display = hasGlobal ? 'block' : 'none';
            globalEmpty.style.display = hasGlobal ? 'none' : 'block';
        }

        const detalhesContent = safeGet('detalhes-content');
        const detalhesEmpty   = safeGet('detalhes-empty');
        if (detalhesContent && detalhesEmpty) {
            const hasSelected = !!getUrlParam('feedback_id');
            detalhesContent.style.display = hasSelected ? 'block' : 'none';
            detalhesEmpty.style.display   = hasSelected ? 'none' : 'block';
        }

        const julgamentoContent = safeGet('julgamento-content');
        const julgamentoEmpty   = safeGet('julgamento-empty');
        if (julgamentoContent && julgamentoEmpty) {
            const hasSelected = !!getUrlParam('feedback_id');
            julgamentoContent.style.display = hasSelected ? 'flex' : 'none';
            julgamentoEmpty.style.display   = hasSelected ? 'none' : 'block';
        }
    }

    function bindGlobalFilters() {
        document.addEventListener('click', function (e) {
            const btn = e.target && (e.target.id === 'gac_apply_global_filters'
                ? e.target
                : (e.target.closest ? e.target.closest('#gac_apply_global_filters') : null));

            if (!btn) return;

            e.preventDefault();

            const st = safeGet('filtro-status');
            const pr = safeGet('filtro-profissional');

            const statusVal = st ? st.value : 'all';
            const userVal   = pr ? pr.value : '0';

            const url = new URL(window.location.href);
            url.searchParams.set('page', 'gac-admin-dashboard');
            url.searchParams.set('gac_admin_tab', 'tabPainelGlobal');
            url.searchParams.set('filter_status', statusVal);
            url.searchParams.set('filter_user', userVal);

            window.location.href = url.toString();
        });
    }

    function bindTabClicks() {
        // Se o layout estiver no modo "server-side tabs" (Opção B),
        // não intercepta o clique: deixa o navegador navegar pelo href.
        const hasClientPanels = document.querySelector('.tab-content .tab-pane, .tab-content .tab-panel');
        if (!hasClientPanels) {
            return;
        }

        document.querySelectorAll('.tab-button').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const tabId = btn.dataset ? btn.dataset.tab : null;
                if (tabId) {
                    switchTab(tabId);
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        prefillDateTime();
        bindTabClicks();
        bindGlobalFilters();

        const initial = getInitialTabId();
        switchTab(initial);
    });

})(jQuery);
