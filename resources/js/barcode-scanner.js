import '../css/barcode-scanner.css';

let activeSession;

function releaseCamera(session) {
    clearTimeout(session.timer);
    session.stream?.getTracks().forEach(track => track.stop());
    session.stream = null;
    session.video.pause();
    session.video.srcObject = null;
}

function stopScan(session = activeSession, focus = false) {
    if (!session) return;
    if (activeSession === session) activeSession = null;
    releaseCamera(session);
    if (session.panel.open) session.panel.close();
    session.panel.remove();
    document.documentElement.classList.remove('barcode-scanner-open');
    session.button.disabled = false;
    session.button.setAttribute('aria-expanded', 'false');
    if (focus && session.input.isConnected) session.input.focus();
}

function isCurrent(session) {
    return activeSession === session && session.field.isConnected;
}

function showStatus(session, message, error = false) {
    session.status.textContent = message;
    session.status.dataset.error = String(error);
    session.cameraStatus.textContent = message;
    session.cameraStatus.dataset.error = String(error);
}

function scanFailed(session, message) {
    releaseCamera(session);
    showStatus(session, message, true);
    session.panel.querySelector('[data-barcode-retry]').hidden = false;
}

function captureCode(session, rawValue) {
    if (!isCurrent(session)) return;
    const value = rawValue.trim();
    const maxLength = session.input.maxLength;
    if (!value || (maxLength > 0 && value.length > maxLength)) {
        showStatus(session, !value
            ? 'Escanea el producto para recibir su código de barras.'
            : `El código supera los ${maxLength} caracteres permitidos. Revisa la lectura antes de continuar.`, true);
        session.readerInput?.focus();
        return;
    }
    session.input.value = value;
    session.input.dispatchEvent(new Event('input', { bubbles: true }));
    session.input.dispatchEvent(new Event('change', { bubbles: true }));
    stopScan(session, true);
    showStatus(session, 'Código capturado. Puedes revisarlo antes de guardar.');
}

function createScannerDialog(mode) {
    const dialog = document.createElement('dialog');
    dialog.id = 'barcode-scanner-dialog';
    dialog.className = 'barcode-camera';
    dialog.dataset.barcodeCamera = '';
    dialog.setAttribute('aria-labelledby', 'barcode-scanner-title');
    dialog.setAttribute('aria-describedby', 'barcode-scanner-instructions');
    dialog.innerHTML = `
        <header class="barcode-camera-header">
            <h2 id="barcode-scanner-title">Escanear código de barras</h2>
            <button type="button" data-barcode-cancel class="barcode-camera-close" aria-label="Cerrar escáner">&times;</button>
        </header>
        <div class="barcode-camera-body">
            <div class="barcode-source-options" role="group" aria-label="Método de escaneo">
                <button type="button" data-barcode-mode="reader" aria-pressed="${mode === 'reader'}">Lector conectado</button>
                <button type="button" data-barcode-mode="camera" aria-pressed="${mode === 'camera'}">Cámara</button>
            </div>
            <section class="barcode-reader-panel" ${mode !== 'reader' ? 'hidden' : ''}>
                <div class="barcode-reader-heading">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5M7 7v10m3-10v10m4-10v10m3-10v10"/></svg>
                    <div><h3>Lectura con escáner</h3><p>NETUM WHS 22 · Modo teclado (HID)</p></div>
                </div>
                <p ${mode === 'reader' ? 'id="barcode-scanner-instructions"' : ''}>Conecta el lector al equipo, apunta al código del producto y presiona el gatillo del escáner.</p>
                <label for="barcode-reader-input">Código recibido del lector</label>
                <input type="text" id="barcode-reader-input" data-barcode-reader-input autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="barcode-reader-help" placeholder="Esperando lectura...">
                <p id="barcode-reader-help">Mantén el cursor en este campo. La lectura se aplica al terminar con Enter o Tab. Si el lector no envía esa tecla, pulsa Usar código.</p>
            </section>
            <section ${mode !== 'camera' ? 'hidden' : ''}>
                <p ${mode === 'camera' ? 'id="barcode-scanner-instructions"' : ''}>Coloca el código de barras horizontalmente frente a la cámara. Al detectarlo, se completará el campo del formulario.</p>
                <video data-barcode-video autoplay muted playsinline aria-label="Vista previa de la cámara"></video>
            </section>
            <p class="barcode-status" data-camera-status role="status" aria-live="polite"></p>
        </div>
        <footer class="barcode-camera-footer">
            <button type="button" data-barcode-apply ${mode !== 'reader' ? 'hidden' : ''}>Usar código</button>
            <button type="button" data-barcode-retry hidden>Reintentar</button>
            <button type="button" data-barcode-cancel>Cancelar escaneo</button>
        </footer>`;
    document.body.append(dialog);
    return dialog;
}

async function startScan(field, mode = 'reader', readerValue = '') {
    stopScan();
    const panel = createScannerDialog(mode);
    const session = {
        field, input: field.querySelector('[data-barcode-input]'),
        button: field.querySelector('[data-barcode-scan]'), panel,
        video: panel.querySelector('[data-barcode-video]'), status: field.querySelector('[data-barcode-status]'),
        cameraStatus: panel.querySelector('[data-camera-status]'),
        readerInput: panel.querySelector('[data-barcode-reader-input]'), mode,
        stream: null, timer: null, lastValue: null,
    };
    activeSession = session;
    const cancel = () => {
        stopScan(session, true);
        showStatus(session, 'Escaneo cancelado. Puedes capturar el código manualmente.');
    };
    panel.addEventListener('cancel', event => { event.preventDefault(); cancel(); });
    panel.addEventListener('close', () => { if (activeSession === session) cancel(); });
    panel.addEventListener('click', event => {
        if (event.target.closest('[data-barcode-cancel]')) cancel();
        else if (event.target.closest('[data-barcode-retry]')) startScan(field, 'camera', session.readerInput.value);
        else if (event.target.closest('[data-barcode-apply]')) captureCode(session, session.readerInput.value);
        else {
            const nextMode = event.target.closest('[data-barcode-mode]')?.dataset.barcodeMode;
            if (nextMode && nextMode !== mode) startScan(field, nextMode, session.readerInput.value);
        }
    });
    session.readerInput.value = readerValue;
    // HID readers type into the focused field, usually ending with Enter or Tab.
    // Never infer the end from a typing delay: a slow reader could send a partial code.
    session.readerInput.addEventListener('keydown', event => {
        if (event.key === 'Enter' || (event.key === 'Tab' && !event.shiftKey && session.readerInput.value.trim())) {
            event.preventDefault();
            event.stopPropagation();
            captureCode(session, session.readerInput.value);
        }
    });
    session.readerInput.addEventListener('input', () => {
        showStatus(session, session.readerInput.value
            ? 'Recibiendo código. Finaliza con Enter, Tab o Usar código.'
            : 'Esperando lectura del lector conectado...');
    });
    panel.showModal();
    document.documentElement.classList.add('barcode-scanner-open');
    session.button.disabled = true;
    session.button.setAttribute('aria-expanded', 'true');
    if (mode === 'reader') {
        showStatus(session, 'Esperando lectura del lector conectado...');
        session.readerInput.focus();
        return;
    }
    showStatus(session, 'Abriendo cámara...');
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        scanFailed(session, 'Para usar la cámara, abre el sistema mediante HTTPS o localhost. También puedes escribir el código o usar un lector conectado.');
        return;
    }
    try {
        const { createBarcodeReader } = await import('./barcode-decoder');
        if (!isCurrent(session)) return;
        const reader = createBarcodeReader();
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: false,
        });
        // A permission prompt can finish after the user cancels or closes the form.
        if (!isCurrent(session)) { stream.getTracks().forEach(track => track.stop()); return; }
        session.stream = stream;
        stream.getVideoTracks().forEach(track => track.addEventListener('ended', () => {
            if (!isCurrent(session)) return;
            scanFailed(session, 'La cámara se desconectó. Intenta escanear de nuevo.');
        }));
        session.video.srcObject = stream;
        await session.video.play();
        if (!isCurrent(session)) return;
        showStatus(session, 'Buscando código de barras...');
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d', { willReadFrequently: true });
        if (!context) throw new Error('canvas');
        const scanFrame = () => {
            if (!isCurrent(session)) {
                if (activeSession === session) stopScan(session);
                return;
            }
            if (session.video.readyState >= 2 && session.video.videoWidth) {
                const scale = Math.min(1, 1280 / session.video.videoWidth);
                canvas.width = Math.round(session.video.videoWidth * scale);
                canvas.height = Math.round(session.video.videoHeight * scale);
                context.drawImage(session.video, 0, 0, canvas.width, canvas.height);
                try {
                    const value = reader.decodeFromCanvas(canvas).getText();
                    if (value && value.length <= session.input.maxLength && value === session.lastValue) {
                        captureCode(session, value);
                        return;
                    }
                    session.lastValue = value;
                } catch {
                    // No readable barcode in this frame. Keep the current field unchanged.
                    session.lastValue = null;
                }
            }
            session.timer = window.setTimeout(scanFrame, 250);
        };
        scanFrame();
    } catch (error) {
        if (!isCurrent(session)) return;
        const message = error.name === 'NotAllowedError'
            ? 'No se autorizó el acceso a la cámara. Permítelo en el navegador o escribe el código.'
            : error.name === 'NotFoundError'
                ? 'No se encontró una cámara. Puedes escribir el código o usar un lector conectado.'
                : error.name === 'NotReadableError'
                    ? 'La cámara está ocupada o no está disponible. Libérala e intenta de nuevo.'
                    : 'No se pudo iniciar el escáner. Intenta de nuevo o escribe el código.';
        scanFailed(session, message);
    }
}

document.addEventListener('click', event => {
    const close = event.target.closest('[data-close-product]');
    if (close && activeSession && close.closest('dialog')?.contains(activeSession.field)) stopScan();
    const button = event.target.closest('[data-barcode-scan]');
    if (button && !button.disabled && !button.closest('fieldset:disabled')) {
        startScan(button.closest('[data-barcode-field]'));
    }
});
// Hardware readers commonly finish with Enter; capturing a code must not submit the product.
document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('[data-barcode-input]')) event.preventDefault();
});
document.addEventListener('close', event => {
    if (activeSession && event.target.contains(activeSession.field)) stopScan();
}, true);
document.addEventListener('cancel', event => {
    if (activeSession && event.target.contains(activeSession.field)) stopScan();
}, true);
document.addEventListener('submit', event => {
    if (activeSession && event.target.contains(activeSession.field)) stopScan();
}, true);
document.addEventListener('visibilitychange', () => { if (document.hidden) stopScan(); });
document.addEventListener('livewire:navigating', () => stopScan());
window.addEventListener('pagehide', () => stopScan());
