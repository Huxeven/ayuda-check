# OCR engine (PaddleOCR.js) setup

AYUDA-CHECK uses the official browser SDK **`@paddleocr/paddleocr-js` 0.4.2**
(PP-OCRv5 mobile models, ONNX Runtime Web on WebAssembly). Text recognition runs
inside the resident's browser; the PHP server stores and checks the results.

## Default: online (no setup)
With internet access, the scanner loads the SDK from esm.sh (fallback: jsDelivr)
and downloads the two model files (about 20 MB) from PaddlePaddle's model server
the first time a document is scanned. The progress bar shows the real download
progress. Later scans reuse the browser cache.

## Optional: offline copy (recommended for the defense demo)
On any computer with internet and Node.js 18+:

```bash
cd tools
npm install
npm run vendor
```

This creates `assets/vendor/` with:

| Folder | Contents |
|---|---|
| `paddleocr/` | PaddleOCR.js bundled for the browser |
| `ort/` | ONNX Runtime Web `.wasm` files |
| `models/` | `PP-OCRv5_mobile_det_onnx_infer.tar`, `PP-OCRv5_mobile_rec_onnx_infer.tar` |
| `pdfjs/` | PDF.js, for reading PDF uploads |

Copy the whole project (including `assets/vendor/`) to the XAMPP computer. The app
detects the local files automatically. On the upload page the engine line then reads
"OCR engine ready" and the engine label ends in "(local)".

## Troubleshooting
* **"PaddleOCR.js could not be loaded"**: there is no internet and no offline copy.
  Run the steps above, or connect to the internet.
* **First scan is slow**: the first scan downloads and compiles the models. Later scans
  are much faster.
* **PDF uploads fail to scan**: PDF.js could not load. Run the offline setup, or upload a
  JPG or PNG photo of the document instead.
* The scanner never pretends: if the engine fails, the stage that failed is shown in red
  and the document stays "not scanned" until a real scan succeeds.
