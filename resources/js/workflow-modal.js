import { createIcons, Printer, X } from 'lucide';
import '../css/workflow-modal.css';

const messageType = 'mezclaspro:workflow-modal';

function initializeNutritionPrint() {
    const button = document.querySelector('[data-nutrition-print]');
    if (!button) return;
    const frame = document.querySelector('[data-nutrition-print-frame]');
    const error = document.querySelector('[data-nutrition-print-error]');
    createIcons({ icons: { Printer }, nameAttr: 'data-workflow-icon', root: button });

    // A login redirect or an error page is never a printable request.
    const checkDocument = () => {
        const doc = frame.contentDocument;
        if (doc && (doc.URL === 'about:blank' || doc.readyState !== 'complete')) return false;
        const valid = doc?.body?.dataset.nutritionDocument === button.dataset.nutritionPrint;
        button.disabled = !valid;
        error.hidden = valid;
        return valid;
    };
    frame.addEventListener('load', checkDocument);
    checkDocument();
    button.addEventListener('click', () => {
        if (checkDocument()) frame.contentWindow.print();
    });
}

function initializeWorkflowModal() {
    const configElement = document.getElementById('workflow-page-config');
    if (!configElement || configElement.dataset.ready) return;
    configElement.dataset.ready = 'true';
    const config = JSON.parse(configElement.textContent);

    if (config.embedded) {
        initializeNutritionPrint();
        const isFrame = window.parent !== window;
        // Only request_popup pages may communicate with the native hospital shell.
        const isNative = config.requestCreation && typeof window.ReactNativeWebView?.postMessage === 'function';
        const isEmbedded = isFrame || isNative;
        if (isNative) document.documentElement.classList.add('workflow-embedded');
        let busy = false;
        const notifyParent = (action, extra = {}) => {
            const message = { type: messageType, action, ...extra };
            if (isNative) {
                window.ReactNativeWebView.postMessage(JSON.stringify(message));
            } else if (isFrame) {
                // The mobile web shell can use another port. Send lifecycle only;
                // its receiver must verify this origin and the iframe window.
                const payload = config.requestCreation
                    ? { type: messageType, action, ...(action === 'busy' ? { busy: Boolean(extra.busy) } : {}) }
                    : message;
                window.parent.postMessage(payload, config.requestCreation ? '*' : window.location.origin);
            }
        };
        notifyParent('ready', { title: document.querySelector('[data-workflow-heading]')?.textContent.replace(/\s+/g, ' ').trim() });
        if (config.requestCreated) notifyParent('saved');
        document.addEventListener('click', (event) => {
            if (!isEmbedded || !event.target.closest('[data-workflow-popup-close], [data-purchase-popup-close]')) return;
            event.preventDefault();
            if (!busy && !config.requestCreation) notifyParent('close');
        });
        document.addEventListener('keydown', (event) => {
            if (!config.requestCreation && event.key === 'Escape' && !event.defaultPrevented && !busy && !window.Swal?.isVisible()) notifyParent('close');
        });
        document.addEventListener('workflow-popup-state', (event) => {
            if (event.detail?.action === 'busy') {
                busy = Boolean(event.detail.busy);
                notifyParent('busy', { busy });
            } else if (event.detail?.action === 'saved') notifyParent('saved');
        });

        if (config.completed) {
            let completed = false;
            const finish = () => {
                if (completed) return;
                completed = true;
                if (isEmbedded) {
                    notifyParent('complete');
                } else if (config.returnTo) {
                    const returnUrl = new URL(config.returnTo, window.location.origin);
                    if (returnUrl.origin === window.location.origin) window.location.assign(returnUrl.href);
                }
            };
            document.addEventListener('workflow-popup-dialog-closed', finish, { once: true });
            const finishWithoutDialog = () => {
                if (!config.waitForConfirmation || !window.Swal?.isVisible()) finish();
            };
            if (document.readyState === 'complete') finishWithoutDialog();
            else window.addEventListener('load', finishWithoutDialog, { once: true });
        }
        return;
    }

    const modal = document.querySelector('[data-workflow-modal]');
    if (!modal) return;
    const frame = modal.querySelector('[data-workflow-frame]');
    const title = modal.querySelector('#workflow-modal-title');
    const loading = modal.querySelector('[data-workflow-loading]');
    const error = modal.querySelector('[data-workflow-error]');
    const closeButton = modal.querySelector('[data-workflow-modal-close]');
    let trigger;
    let activeUrl;
    let timeout;
    let completed = false;
    let saved = false;
    let busy = false;
    let purchaseOrder = false;
    let requestCreation = false;
    createIcons({ icons: { X }, nameAttr: 'data-workflow-icon', root: modal });

    const positionCreationModal = () => {
        if (!requestCreation) return;
        const area = document.querySelector('.admin-content')?.getBoundingClientRect();
        const inset = window.innerWidth <= 640 ? 6 : 12;
        const left = area ? Math.max(inset, Math.min(area.left + 4, window.innerWidth - 260)) : inset;
        const right = area ? Math.min(window.innerWidth - inset, area.right - 4) : window.innerWidth - inset;
        const top = area ? Math.max(inset, Math.min(area.top + 4, window.innerHeight - 240)) : inset;
        modal.style.setProperty('--request-modal-left', `${left}px`);
        modal.style.setProperty('--request-modal-top', `${top}px`);
        modal.style.setProperty('--request-modal-width', `${Math.max(240, right - left)}px`);
        modal.style.setProperty('--request-modal-height', `${window.innerHeight - top - inset}px`);
    };
    const stopLoading = () => {
        clearTimeout(timeout);
        loading.hidden = true;
        modal.removeAttribute('aria-busy');
    };
    const loadFrame = () => {
        clearTimeout(timeout);
        loading.hidden = false;
        error.hidden = true;
        modal.setAttribute('aria-busy', 'true');
        frame.src = activeUrl;
        timeout = window.setTimeout(() => {
            stopLoading();
            error.hidden = false;
        }, 30000);
    };
    frame.addEventListener('load', () => {
        if (!modal.open || frame.getAttribute('src') === 'about:blank') return;
        stopLoading();
    });
    modal.querySelector('[data-workflow-retry]').addEventListener('click', loadFrame);
    closeButton.addEventListener('click', () => modal.close());
    modal.addEventListener('cancel', (event) => {
        if (busy || requestCreation) event.preventDefault();
        try {
            if (frame.contentWindow?.Swal?.isVisible()) event.preventDefault();
        } catch {
            // An expired session may redirect the frame outside the application.
        }
    });
    modal.addEventListener('close', () => {
        stopLoading();
        frame.src = 'about:blank';
        document.documentElement.classList.remove('workflow-modal-open');
        trigger?.focus({ preventScroll: true });
        if (saved) refreshAfterSave();
    });

    function refreshAfterSave() {
        if (document.querySelector('[data-preparation-rows]')) {
            document.dispatchEvent(new Event('preparation:refresh'));
        } else {
            window.location.reload();
        }
    }

    // Delegation also covers rows replaced by Livewire sorting and pagination.
    const openFromLink = (event) => {
        const link = event.target.closest('[data-approval-popup], [data-dispensing-popup], [data-purchase-order-popup], [data-request-create-popup], [data-nutrition-detail-popup]');
        if (!link) return;
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        if (modal.open) return;
        trigger = link.closest('[data-request-create-menu]')?.querySelector('button') || link;
        purchaseOrder = link.hasAttribute('data-purchase-order-popup');
        requestCreation = link.hasAttribute('data-request-create-popup');
        const nutritionDetail = link.hasAttribute('data-nutrition-detail-popup');
        if (purchaseOrder) url.searchParams.set('purchase_popup', '1');
        if (requestCreation) url.searchParams.set('request_popup', '1');
        if (nutritionDetail) url.searchParams.set('detail_popup', '1');
        modal.classList.toggle('workflow-modal--nutrition-detail', nutritionDetail);
        modal.classList.toggle('workflow-modal--request-creation', requestCreation);
        modal.setAttribute('closedby', requestCreation ? 'none' : 'closerequest');
        positionCreationModal();
        activeUrl = url.href;
        completed = false;
        saved = false;
        busy = false;
        closeButton.disabled = false;
        if (nutritionDetail) title.textContent = 'Solicitud de nutrición parenteral';
        else if (requestCreation) title.textContent = link.dataset.requestCreatePopup;
        else if (purchaseOrder) title.textContent = 'Nueva orden de compra';
        else title.textContent = link.hasAttribute('data-dispensing-popup') ? 'Dispensar mezcla' : 'Aprobaci\u00f3n de mezcla';
        frame.title = title.textContent;
        modal.showModal();
        document.documentElement.classList.add('workflow-modal-open');
        closeButton.focus();
        loadFrame();
    };
    const receiveMessage = (event) => {
        if (!modal.open || event.origin !== window.location.origin || event.source !== frame.contentWindow
            || event.data?.type !== messageType) return;
        if (event.data.action === 'ready') {
            stopLoading();
            error.hidden = true;
            if (typeof event.data.title === 'string' && event.data.title) {
                title.textContent = event.data.title;
                frame.title = event.data.title;
            }
        } else if (event.data.action === 'close') {
            if (!busy && !requestCreation) modal.close();
        } else if (purchaseOrder && event.data.action === 'busy') {
            busy = Boolean(event.data.busy);
            closeButton.disabled = busy;
        } else if ((purchaseOrder || requestCreation) && event.data.action === 'saved') {
            saved = true;
        } else if (requestCreation && event.data.action === 'complete') {
            saved = true;
        } else if (event.data.action === 'complete' && !completed) {
            completed = true;
            modal.close();
            refreshAfterSave();
        }
    };
    document.addEventListener('click', openFromLink);
    window.addEventListener('message', receiveMessage);
    window.addEventListener('resize', positionCreationModal);
    document.addEventListener('livewire:navigating', () => {
        if (modal.open) modal.close();
        clearTimeout(timeout);
        document.removeEventListener('click', openFromLink);
        window.removeEventListener('message', receiveMessage);
        window.removeEventListener('resize', positionCreationModal);
    }, { once: true });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeWorkflowModal);
else initializeWorkflowModal();
document.addEventListener('livewire:navigated', initializeWorkflowModal);
