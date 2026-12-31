// Loaded only on the claim form library pages (platform admin).
// pdf.js draws the form's pages for the layout editor; pdf-lib re-saves an uploaded form without
// compressed object streams so the server's PDF filler can read it.
import * as pdfjs from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { PDFDocument } from 'pdf-lib';

pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

export async function loadPdf(url) {
    return pdfjs.getDocument({ url, withCredentials: true, isEvalSupported: false }).promise;
}

export async function renderPage(doc, pageNumber, canvas, width) {
    const page = await doc.getPage(pageNumber);
    const base = page.getViewport({ scale: 1 });
    const ratio = window.devicePixelRatio || 1;
    const viewport = page.getViewport({ scale: (width / base.width) * ratio });
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    canvas.style.width = width + 'px';
    canvas.style.height = (viewport.height / ratio) + 'px';
    await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
}

/** The same PDF re-saved in a simpler layout. Returns null if the browser can't read it either. */
export async function makeReadable(file) {
    try {
        const doc = await PDFDocument.load(await file.arrayBuffer(), { ignoreEncryption: true, updateMetadata: false });
        const bytes = await doc.save({ useObjectStreams: false });
        return new File([bytes], 'readable.pdf', { type: 'application/pdf' });
    } catch (e) {
        console.warn('Could not re-save PDF', e);
        return null;
    }
}

// The build drops exports from entry files, so the pages reach these through window.
window.TTMedClaimForms = { loadPdf, renderPage, makeReadable };
