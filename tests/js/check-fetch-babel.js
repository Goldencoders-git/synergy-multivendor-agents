// Babel parse/transform check for the 5 cleaned Fetch.jsx files (no write output).
const babel = require('@babel/core');
const path = require('path');
const files = [
  'assets/src/management/api/Fetch.jsx',
  'assets/src/support/api/Fetch.jsx',
  'assets/src/freelance/api/Fetch.jsx',
  'assets/src/invoice/api/Fetch.jsx',
  'assets/src/payment/api/Fetch.jsx',
];
let fail = 0;
for (const f of files) {
  const full = path.resolve(__dirname, '..', '..', f);
  try {
    babel.transformFileSync(full, {
      presets: [require.resolve('@babel/preset-env'), require.resolve('@babel/preset-react')],
      filename: full,
    });
    console.log('babel OK: ' + f);
  } catch (e) {
    fail = 1;
    console.log('babel FAIL: ' + f + ' -> ' + e.message.split('\n')[0]);
  }
}
process.exit(fail);
