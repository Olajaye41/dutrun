const fs = require('fs/promises');
const path = require('path');
const { pathToFileURL } = require('url');
const puppeteer = require('../puppeteer-compare/node_modules/puppeteer-core');

const jobs = [
  { source: 'assets/img/heroImg-Dxcp0pIp.webp', target: 'assets/img/heroImg-Dxcp0pIp-optimized.webp', width: 1200, quality: 0.84 },
  { source: 'assets/img/customers.webp', target: 'assets/img/customers-optimized.webp', width: 336, quality: 0.86 },
  { source: 'assets/img/people-BUL2Vl5j.webp', target: 'assets/img/people-BUL2Vl5j-optimized.webp', width: 900, quality: 0.84 },
  { source: 'assets/img/service1.webp', target: 'assets/img/service1-optimized.webp', width: 600, quality: 0.84 },
  { source: 'assets/img/service2.webp', target: 'assets/img/service2-optimized.webp', width: 600, quality: 0.84 },
  { source: 'assets/img/service3.webp', target: 'assets/img/service3-optimized.webp', width: 600, quality: 0.84 },
  { source: 'assets/img/service4.webp', target: 'assets/img/service4-optimized.webp', width: 600, quality: 0.84 },
  { source: 'assets/img/service5.png', target: 'assets/img/service5.webp', width: 600, quality: 0.86 },
  { source: 'assets/img/handfans/SOCIAL MEDIA.jpg', target: 'assets/img/handfans/SOCIAL MEDIA.webp', width: 1200, quality: 0.84 },
  { source: 'assets/img/handfans/dark_wood_bg.png', target: 'assets/img/handfans/dark_wood_bg.webp', width: 1024, quality: 0.82 },
  { source: 'assets/img/handfans/fan_customer_review.jpg', target: 'assets/img/handfans/fan_customer_review.webp', width: 800, quality: 0.84 },
  { source: 'assets/img/handfans/hand fan 1.png', target: 'assets/img/handfans/hand fan 1.webp', width: 300, quality: 0.86 },
  { source: 'assets/img/handfans/hand fan 3.png', target: 'assets/img/handfans/hand fan 3.webp', width: 300, quality: 0.86 },
  { source: 'assets/img/handfans/hand fan 4.png', target: 'assets/img/handfans/hand fan 4.webp', width: 300, quality: 0.86 },
  { source: 'assets/img/handfans/hand fan 5.png', target: 'assets/img/handfans/hand fan 5.webp', width: 300, quality: 0.86 },
  { source: 'assets/img/handfans/hand fan dimension1.jpg', target: 'assets/img/handfans/hand fan dimension1.webp', width: 600, quality: 0.9 },
  { source: 'assets/img/handfans/hand fan dimension2.jpg', target: 'assets/img/handfans/hand fan dimension2.webp', width: 600, quality: 0.9 },
  { source: 'assets/img/handfans/hand fan dimension3.jpg', target: 'assets/img/handfans/hand fan dimension3.webp', width: 600, quality: 0.9 },
  { source: 'assets/img/handfans/hand fan dimension4.jpg', target: 'assets/img/handfans/hand fan dimension4.webp', width: 600, quality: 0.9 },
  { source: 'assets/img/handfans/hand fan dimension6.jpg', target: 'assets/img/handfans/hand fan dimension6.webp', width: 600, quality: 0.9 },
  { source: 'assets/img/DUTRUN LOGO.png', target: 'assets/img/DUTRUN LOGO.webp', width: 418, quality: 0.92 }
];

async function optimizeImage(page, job) {
  const source = pathToFileURL(path.resolve(job.source)).href;
  const dataUrl = await page.evaluate(async ({ source, width, quality }) => {
    const image = new Image();
    image.src = source;
    await image.decode();

    const scale = Math.min(1, width / image.naturalWidth);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(image.naturalWidth * scale);
    canvas.height = Math.round(image.naturalHeight * scale);
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/webp', quality);
  }, { source, width: job.width, quality: job.quality });

  const output = Buffer.from(dataUrl.split(',')[1], 'base64');
  await fs.writeFile(job.target, output);
  return output.length;
}

async function main() {
  const browser = await puppeteer.launch({
    executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    headless: true,
    args: ['--allow-file-access-from-files', '--no-sandbox']
  });
  const page = await browser.newPage();
  await page.goto(pathToFileURL(path.resolve('index.html')).href, { waitUntil: 'domcontentloaded' });

  try {
    let before = 0;
    let after = 0;
    for (const job of jobs) {
      before += (await fs.stat(job.source)).size;
      after += await optimizeImage(page, job);
    }
    console.log(JSON.stringify({ jobs: jobs.length, before, after, saved: before - after }, null, 2));
  } finally {
    await browser.close();
  }
}

main().catch(error => {
  console.error(error);
  process.exit(1);
});
