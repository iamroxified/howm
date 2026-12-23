import * as pdfjsLib from 'pdfjs-dist';
import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import './protected-reader.css';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

const reader = document.getElementById('protected-reader');

if (reader) {
    const canvas = document.getElementById('reader-canvas');
    const pageStatus = document.getElementById('reader-page-status');
    const errorMessage = document.getElementById('reader-error');
    const previousButton = document.getElementById('reader-prev');
    const nextButton = document.getElementById('reader-next');
    const zoomOutButton = document.getElementById('reader-zoom-out');
    const zoomInButton = document.getElementById('reader-zoom-in');

    let documentProxy;
    let pageNumber = 1;
    let zoom = 1;
    let renderTask;

    const showError = message => {
        errorMessage.textContent = message;
        errorMessage.classList.remove('d-none');
        pageStatus.textContent = 'Book unavailable';
    };

    const updateControls = () => {
        previousButton.disabled = pageNumber <= 1;
        nextButton.disabled = !documentProxy || pageNumber >= documentProxy.numPages;
        pageStatus.textContent = documentProxy
            ? `Page ${pageNumber} of ${documentProxy.numPages}`
            : 'Loading book…';
    };

    const renderPage = async () => {
        if (!documentProxy) {
            return;
        }

        try {
            renderTask?.cancel();
            const page = await documentProxy.getPage(pageNumber);
            const baseViewport = page.getViewport({ scale: 1 });
            const availableWidth = Math.max(240, reader.clientWidth - 32);
            const scale = Math.min(1.7, (availableWidth / baseViewport.width) * zoom);
            const viewport = page.getViewport({ scale });
            const outputScale = Math.min(window.devicePixelRatio || 1, 2);
            const context = canvas.getContext('2d');

            canvas.width = Math.floor(viewport.width * outputScale);
            canvas.height = Math.floor(viewport.height * outputScale);
            canvas.style.width = `${Math.floor(viewport.width)}px`;
            canvas.style.height = `${Math.floor(viewport.height)}px`;

            renderTask = page.render({
                canvasContext: context,
                viewport,
                transform: outputScale === 1 ? null : [outputScale, 0, 0, outputScale, 0, 0],
            });

            await renderTask.promise;
            errorMessage.classList.add('d-none');
            updateControls();
        } catch (error) {
            if (error.name !== 'RenderingCancelledException') {
                showError('The book page could not be rendered. Please reload the reader and try again.');
                console.error('Protected PDF page render failed.', error);
            }
        }
    };

    previousButton.addEventListener('click', () => {
        if (pageNumber > 1) {
            pageNumber -= 1;
            renderPage();
        }
    });

    nextButton.addEventListener('click', () => {
        if (documentProxy && pageNumber < documentProxy.numPages) {
            pageNumber += 1;
            renderPage();
        }
    });

    zoomOutButton.addEventListener('click', () => {
        zoom = Math.max(0.7, zoom - 0.1);
        renderPage();
    });

    zoomInButton.addEventListener('click', () => {
        zoom = Math.min(2, zoom + 0.1);
        renderPage();
    });

    reader.addEventListener('contextmenu', event => event.preventDefault());
    reader.addEventListener('selectstart', event => event.preventDefault());
    reader.addEventListener('dragstart', event => event.preventDefault());

    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && ['p', 's'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        }
    });

    window.addEventListener('resize', () => {
        if (documentProxy) {
            renderPage();
        }
    });

    pdfjsLib.getDocument({
        url: reader.dataset.pdfUrl,
        withCredentials: true,
        disableRange: true,
        disableStream: true,
    }).promise
        .then(loadedDocument => {
            documentProxy = loadedDocument;
            updateControls();
            return renderPage();
        })
        .catch(error => {
            console.error('Protected PDF could not be loaded.', error);
            showError('The protected book could not be loaded. Please reload the page or contact support.');
        });
}
