/**
 * laravel-mix@6 config.js uses require('yargs/yargs'). On yargs 17+ with Node 22+
 * that subpath is treated as ESM and breaks Mix on Laravel Cloud.
 */
const fs = require('fs');
const path = require('path');

const configPath = path.join(__dirname, '..', 'node_modules', 'laravel-mix', 'src', 'config.js');

if (!fs.existsSync(configPath)) {
    process.exit(0);
}

const source = fs.readFileSync(configPath, 'utf8');
const patched = source.replace("require('yargs/yargs')", "require('yargs')");

if (patched === source) {
    process.exit(0);
}

fs.writeFileSync(configPath, patched);
console.log('patch-laravel-mix-yargs: use require("yargs") for Node 22+ compatibility');