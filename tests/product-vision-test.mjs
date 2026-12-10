import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
// Import as a module even when the repository has no package.json.
const source=readFileSync(new URL('../assets/product-vision.js',import.meta.url),'utf8');
const {matchText,categoryDecision,resolveProduct}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
const cases=[
 ['Casio ES model text',()=>assert.equal(matchText('CASIO fx-991ES PLUS','calculator'),'casio_991es_plus')],
 ['Casio EX model text',()=>assert.equal(matchText('CASIO fx-991EX','calculator'),'casio_991')],
 ['TI model text',()=>assert.equal(matchText('TI-84 Plus CE','calculator'),'ti84_calc')],
 ['Ambiguous calculator text',()=>assert.equal(matchText('991EX 991ES PLUS','calculator'),null)],
 ['Arduino brand alone insufficient',()=>assert.equal(resolveProduct('board','ARDUINO').status,'uncertain')],
 ['Board model text suggests kit with confirmation',()=>assert.deepEqual(resolveProduct('board','ARDUINO UNO R3').ids,['arduino_uno'])],
 ['Raspberry Pi brand alone insufficient',()=>assert.equal(resolveProduct('board','Raspberry Pi').status,'uncertain')],
 ['Circuit board visual scores remain uncertain',()=>assert.equal(resolveProduct('board','',[{label:'a Raspberry Pi 4 Model B single board computer with Ethernet and USB ports',score:.72},{label:'a different electronic circuit board',score:.27}]).status,'uncertain')],
 ['Unsupported fruit rejected',()=>assert.equal(categoryDecision([{label:'fruit or food',score:.845},{label:'a person or animal',score:.06}]).status,'unsupported')],
 ['Low category margin uncertain',()=>assert.equal(categoryDecision([{label:'a handheld scientific or graphing calculator',score:.51},{label:'fruit or food',score:.45}]).status,'uncertain')],
 ['Visual equipment suggestion',()=>assert.deepEqual(resolveProduct('architecture','',[{label:'Rotring technical drawing pens and a drafting T-square',score:.997},{label:'a different item in this category',score:.003}]).ids,['architecture_set'])],
 ['Calculator without text not guessed',()=>assert.equal(resolveProduct('calculator','',[{label:'a Casio fx-991EX ClassWiz scientific calculator',score:.99},{label:'a different handheld calculator model',score:.01}]).status,'uncertain')],
];
for(const [label,run] of cases){run();console.log('PASS - '+label);}
console.log(`${cases.length}/${cases.length} passed (decision rules, not live ML inference)`);
