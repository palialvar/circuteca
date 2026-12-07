// Los códigos de libros EAN-13 comienzan con 978 o 979 e incluyen un dígito de control.
export function validatedScannedIsbn(value) {
    const isbn = String(value ?? '').replace(/[\s-]/g, '');
    if (!/^(978|979)\d{10}$/.test(isbn)) return null;

    const sum = [...isbn.slice(0, 12)].reduce((total, digit, index) =>
        total + Number(digit) * (index % 2 === 0 ? 1 : 3), 0);
    return (10 - sum % 10) % 10 === Number(isbn[12]) ? isbn : null;
}

export async function createIsbnReader() {
    const [{ BrowserMultiFormatReader }, { BarcodeFormat, DecodeHintType }] = await Promise.all([
        import('@zxing/browser'),
        import('@zxing/library'),
    ]);
    return new BrowserMultiFormatReader(
        new Map([[DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.EAN_13]]]),
        { delayBetweenScanAttempts: 200, delayBetweenScanSuccess: 500 },
    );
}
