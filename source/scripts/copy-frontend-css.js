'use strict';

const fs = require('fs');
const path = require('path');
const rtlcss = require('rtlcss');

const root = path.join(__dirname, '..');
const source = path.join(root, 'src', 'frontend', 'style.css');
const assets = path.join(root, 'assets');

fs.mkdirSync(assets, { recursive: true });

const css = fs.readFileSync(source, 'utf8');
fs.writeFileSync(path.join(assets, 'style-frontend.css'), css);
fs.writeFileSync(path.join(assets, 'style-frontend-rtl.css'), rtlcss.process(css));
