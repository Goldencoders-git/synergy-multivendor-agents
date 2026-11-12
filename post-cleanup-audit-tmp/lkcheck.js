// Read-only lockfile/package.json consistency check. No installs, no writes.
const fs = require('fs');
const path = 'D:/wamp64/www/wordpressProjects/wp-content/plugins/synergy-multivendor-agents';
const pkg = JSON.parse(fs.readFileSync(path + '/package.json', 'utf8'));
const lock = JSON.parse(fs.readFileSync(path + '/package-lock.json', 'utf8'));

console.log('lockfileVersion:', lock.lockfileVersion, '| npm expects >=3 for npm 9+');
console.log('lock name:', lock.name, '| pkg name:', pkg.name || '(none)', '| match:', lock.name === pkg.name);

const deps = { ...pkg.dependencies, ...pkg.devDependencies };
const rootLock = lock.packages[''];
console.log('lock root has dependencies:', Object.keys(rootLock.dependencies || {}).length,
    'devDependencies:', Object.keys(rootLock.devDependencies || {}).length);

const inLockRoot = (d) => Object.assign({}, rootLock.dependencies, rootLock.devDependencies)[d];
const lockNode = (d) => lock.packages['node_modules/' + d];

let missingInLockRoot = [], lockMissingNodeEntry = [], versionMismatch = [];
for (const [d, wanted] of Object.entries(deps)) {
    const rl = inLockRoot(d);
    if (!rl) { missingInLockRoot.push(d); continue; }
    const node = lockNode(d);
    if (!node) { lockMissingNodeEntry.push(d); continue; }
    if (node.version && !require(require.resolve('semver')) ? true : true) {}
    // simple semver range check without deps: compare major against requested range loosely
    versionMismatch.push({ dep: d, wanted, locked: node.version, rootDeclared: rl.version || rl });
}
console.log('\n-- deps declared in package.json but NOT in lockfile root:', missingInLockRoot.length);
missingInLockRoot.forEach(d => console.log('   MISSING:', d));
console.log('\n-- lockfile root entries but missing node_modules entry (should be 0):', lockMissingNodeEntry.length, lockMissingNodeEntry.slice(0, 10).join(', '));
console.log('\n-- sample version records (wanted vs locked, first 15):');
versionMismatch.slice(0, 15).forEach(v => console.log(`   ${v.dep}  wanted=${v.wanted}  locked=${v.locked}  rootDecl=${v.rootDeclared || '-'}`));

// sanity: is every dep actually installed in node_modules?
console.log('\n-- node_modules presence check (sample 10 + full count):');
let notInstalled = [], installed = 0;
for (const d of Object.keys(deps)) {
    if (fs.existsSync(path + '/node_modules/' + d)) installed++; else notInstalled.push(d);
}
console.log(`   installed=${installed}/${Object.keys(deps).length}`);
notInstalled.forEach(d => console.log('   NOT INSTALLED:', d));

// react presence and version
try {
    const rp = fs.readFileSync(path + '/node_modules/react/package.json', 'utf8');
    console.log('\nreact installed version:', JSON.parse(rp).version);
} catch (e) { console.log('\nreact: not installed'); }
try {
    const rp2 = fs.readFileSync(path + '/node_modules/@base-ui/react/package.json', 'utf8');
    console.log('@base-ui/react installed version:', JSON.parse(rp2).version);
} catch (e) { console.log('@base-ui/react: not installed (check whether it resolves on npm at all)'); }

// extract-only lock scanning for @base-ui
const lockRaw = fs.readFileSync(path + '/package-lock.json', 'utf8');
console.log('@base-ui mentioned in lockfile:', lockRaw.includes('@base-ui/react'));
console.log('cypress entry in lock:', /node_modules\/cypress"/.test(lockRaw));
console.log('lock package count:', Object.keys(lock.packages).length);
