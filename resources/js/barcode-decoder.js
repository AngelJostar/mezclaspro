import { BrowserMultiFormatOneDReader } from '@zxing/browser';

export function createBarcodeReader() {
    return new BrowserMultiFormatOneDReader();
}
