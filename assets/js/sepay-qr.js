document.querySelectorAll('[data-sepay-qr]').forEach((image) => {
    try {
        const qr = qrcode(0, 'M');
        qr.addData(image.dataset.sepayQr);
        qr.make();
        image.src = qr.createDataURL(6, 24);
        image.hidden = false;
    } catch (error) {
        console.error('Could not display the transfer QR.', error);
    }
});
