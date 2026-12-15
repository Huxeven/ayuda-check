// Optional: make AYUDA-CHECK's OCR work without internet.
// Run once on a computer with internet:   cd tools  &&  npm install  &&  npm run vendor
// Output goes to assets/vendor/ (the app detects it automatically).
import { build } from 'esbuild';
import { mkdir, copyFile, readdir, writeFile, stat } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const vendor = path.resolve(here, '..', 'assets', 'vendor');
const require = createRequire(import.meta.url);
const step = (m) => console.log('\n> ' + m);

step('Bundling PaddleOCR.js for the browser');
await mkdir(path.join(vendor, 'paddleocr'), { recursive: true });
await writeFile(path.join(here, '.entry.mjs'), "export { PaddleOCR } from '@paddleocr/paddleocr-js';\n");
await build({
  entryPoints: { 'paddleocr.bundle': path.join(here, '.entry.mjs') },
  outdir: path.join(vendor, 'paddleocr'),
  outExtension: { '.js': '.mjs' },
  bundle: true, format: 'esm', splitting: true, platform: 'browser', target: 'es2020', minify: true,
  // OpenCV.js and ONNX Runtime contain Node-only branches that never run in a browser
  external: ['fs', 'path', 'crypto', 'os', 'url', 'module', 'worker_threads', 'perf_hooks', 'child_process'],
  logLevel: 'warning',
});

step('Copying ONNX Runtime Web WebAssembly files');
const ortDist = path.join(path.dirname(require.resolve('onnxruntime-web/package.json')), 'dist');
await mkdir(path.join(vendor, 'ort'), { recursive: true });
for (const f of await readdir(ortDist)) {
  if (/^ort-wasm.*\.(wasm|mjs)$/.test(f)) await copyFile(path.join(ortDist, f), path.join(vendor, 'ort', f));
}

step('Copying PDF.js');
const pdfBuild = path.join(path.dirname(require.resolve('pdfjs-dist/package.json')), 'build');
await mkdir(path.join(vendor, 'pdfjs'), { recursive: true });
for (const f of ['pdf.min.mjs', 'pdf.worker.min.mjs']) await copyFile(path.join(pdfBuild, f), path.join(vendor, 'pdfjs', f));

step('Downloading the PP-OCRv5 mobile models (about 20 MB)');
await mkdir(path.join(vendor, 'models'), { recursive: true });
const base = 'https://paddle-model-ecology.bj.bcebos.com/paddlex/official_inference_model/paddle3.0.0/';
for (const name of ['PP-OCRv5_mobile_det_onnx_infer.tar', 'PP-OCRv5_mobile_rec_onnx_infer.tar']) {
  const res = await fetch(base + name);
  if (!res.ok) throw new Error('Download failed: ' + name + ' (HTTP ' + res.status + ')');
  const buf = Buffer.from(await res.arrayBuffer());
  await writeFile(path.join(vendor, 'models', name), buf);
  console.log('  ' + name + ' ' + (buf.length / 1048576).toFixed(1) + ' MB');
}
const s = await stat(path.join(vendor, 'paddleocr', 'paddleocr.bundle.mjs'));
console.log('\nDone. assets/vendor is ready (bundle ' + (s.size / 1048576).toFixed(1) + ' MB). Reload the upload page: the OCR engine line should say "(local)".');
