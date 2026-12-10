const groups={calculator:'a handheld scientific or graphing calculator',board:'an electronic development circuit board',book:'a printed textbook',medical:'a white medical laboratory coat or dissection tools',architecture:'technical drawing pens or a drafting T-square',other:'a miscellaneous household object',fruit:'fruit or food',phone:'a smartphone or laptop',person:'a person or animal',blank:'a blank or blurry photograph'};
const candidates={calculator:['casio_991','casio_991es_plus','ti84_calc'],board:['arduino_uno','raspberry_pi'],book:['stewart_calc'],medical:['medical_coat'],architecture:['architecture_set']};
const descriptions={casio_991:'a Casio fx-991EX ClassWiz scientific calculator',casio_991es_plus:'a Casio fx-991ES PLUS scientific calculator',ti84_calc:'a Texas Instruments TI-84 Plus CE graphing calculator',arduino_uno:'an Arduino Uno R3 microcontroller board with USB connector and Arduino logo',raspberry_pi:'a Raspberry Pi 4 Model B single board computer with Ethernet and USB ports',stewart_calc:'a Stewart Calculus Early Transcendentals textbook',medical_coat:'a white medical lab coat and dissection instrument set',architecture_set:'Rotring technical drawing pens and a drafting T-square'};
export function matchText(text,group){const t=text.toUpperCase().replace(/[^A-Z0-9]/g,''); const rules={casio_991:/991EX/,casio_991es_plus:/991ESPLUS/,ti84_calc:/TI84PLUSCE/,arduino_uno:/ARDUINO.*UNOR3|UNOR3.*ARDUINO/,raspberry_pi:/RASPBERRYPI4MODELB/,stewart_calc:/STEWART.*CALCULUS|CALCULUS.*STEWART/};const hits=(candidates[group]||[]).filter(k=>rules[k]?.test(t));return hits.length===1?hits[0]:null;}
export function boardEvidence(text){const t=text.toUpperCase();return {arduino:/\bARDUINO\b/.test(t),raspberry:/RASPBERRY\s*PI/.test(t)};}

let modelPromise, workerPromise, libraryPromise;
let report = () => {};
function loadOCR() {
  if (globalThis.Tesseract) return Promise.resolve(globalThis.Tesseract);
  if (!libraryPromise) {
    libraryPromise = new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@6.0.1/dist/tesseract.min.js';
      script.onload = () => globalThis.Tesseract ? resolve(globalThis.Tesseract) : reject(new Error('OCR unavailable'));
      script.onerror = () => { script.remove(); reject(new Error('Could not load OCR')); };
      document.head.append(script);
    });
    libraryPromise.catch(() => { libraryPromise = null; });
  }
  return libraryPromise;
}
async function getOCR() {
  if (!workerPromise) {
    workerPromise = loadOCR().then(Tesseract => Tesseract.createWorker('eng', 1, {
      logger: p => report(`Reading model text: ${p.status} ${Math.round((p.progress || 0) * 100)}%`)
    }));
    workerPromise.catch(() => { workerPromise = null; });
  }
  return workerPromise;
}
async function getModel() {
  if (!modelPromise) {
    modelPromise = (async () => {
      const {pipeline, env} = await import('https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.8.1');
      env.allowLocalModels = false;
      env.backends.onnx.wasm.numThreads = 1;
      return pipeline('zero-shot-image-classification', 'Xenova/clip-vit-base-patch32', {
        device: 'wasm', dtype: 'q8',
        progress_callback: p => report(p.status === 'progress' ? `Downloading AI model: ${Math.round(p.progress || 0)}%` : 'Preparing image recognition…')
      });
    })();
    modelPromise.catch(() => { modelPromise = null; });
  }
  return modelPromise;
}
async function readText(img, group) {
  const worker = await getOCR();
  async function scan(x,y,w,h,gray) {
    const canvas = document.createElement('canvas');
    const scale = Math.min(3,1800/Math.max(w,h));
    canvas.width = Math.max(1,Math.round(w*scale));
    canvas.height = Math.max(1,Math.round(h*scale));
    const ctx = canvas.getContext('2d');
    if(gray) ctx.filter = 'grayscale(1) contrast(1.5)';
    ctx.drawImage(img,x,y,w,h,0,0,canvas.width,canvas.height);
    await worker.setParameters({tessedit_pageseg_mode:'11'});
    return (await worker.recognize(canvas)).data.text;
  }
  const w=img.naturalWidth,h=img.naturalHeight;
  let text=await scan(0,0,w,h,false);
  if(!matchText(text,group)&&group==='board') text+='\n'+await scan(w*.15,h*.15,w*.70,h*.65,true);
  if(!matchText(text,group)&&group==='calculator') text+='\n'+await scan(0,0,w,h*.40,true);
  return text;
}
export function categoryDecision(scores) {
  const sorted = [...scores].sort((a,b)=>b.score-a.score);
  const top=sorted[0];
  const group=Object.keys(groups).find(k=>groups[k]===top?.label);
  if (!group || sorted.length<2 || top.score<0.50 || top.score-sorted[1].score<0.15) return {status:'uncertain', group:null};
  return {status:candidates[group]?'supported':'unsupported',group};
}
export function resolveProduct(group, text, detail=[]) {
  const ids=candidates[group] || [];
  const exact=matchText(text,group);
  if(exact) return {status:'suggested',ids:[exact],message:'Confirm the exact model and included items before estimating.'};
  const brand=boardEvidence(text);
  let message='Exact model uncertain. Choose only if you can verify the product.';
  if(group==='board'&&brand.arduino&&!brand.raspberry) message='Arduino brand detected. Verify Uno R3 and that the complete starter kit is included.';
  if(group==='board'&&brand.raspberry&&!brand.arduino) message='Raspberry Pi brand detected. Verify the model and 4GB RAM.';
  const ranked=[...detail].sort((a,b)=>b.score-a.score);
  const best=ids.find(k=>descriptions[k]===ranked[0]?.label);
  if(best&&ranked.length>1&&ranked[0].score>=0.65&&ranked[0].score-ranked[1].score>=0.20&&group!=='calculator'&&group!=='board') {
    return {status:'suggested',ids:[best],message:'Visual suggestion only. Confirm the exact item and included components.'};
  }
  return {status:'uncertain',ids,message};
}
export async function identifyPhoto(file,onProgress=()=>{}) {
  report=onProgress;
  if (!file || !['image/jpeg','image/png','image/webp'].includes(file.type) || file.size>5*1024*1024) throw new Error('Choose a JPEG, PNG or WEBP photo up to 5 MB.');
  const url=URL.createObjectURL(file);
  try {
    const img=new Image(); img.src=url; await img.decode();
    if(img.naturalWidth*img.naturalHeight>12000000) throw new Error('Choose a photo up to 12 megapixels.');
    const model=await getModel();
    report('Recognizing product category…');
    const category=categoryDecision(await model(url,Object.values(groups)));
    if(category.status==='unsupported') return {status:'unsupported',ids:[],message:'Unsupported category. No automatic price estimate. Use name search if you know the exact supported model.'};
    if(category.status==='uncertain') return {status:'uncertain',ids:[],message:'Unable to identify the category reliably. Try a clearer photo or search by exact model name.'};
    let text='';
    try { text=await readText(img,category.group); } catch(e) { report('Text recognition unavailable; checking visual evidence…'); }
    let detail=[];
    if(!matchText(text,category.group)) {
      const labels=candidates[category.group].map(k=>descriptions[k]);
      labels.push(category.group==='calculator'?'a different handheld calculator model':category.group==='board'?'a different electronic circuit board':'a different item in this category');
      report('Checking product model…');
      detail=await model(url,labels);
    }
    const answer=resolveProduct(category.group,text,detail);
    if(answer.ids.length===1&&answer.ids[0]==='arduino_uno') answer.message+=' A board alone is not a complete starter kit.';
    if(answer.ids.length===1&&answer.ids[0]==='raspberry_pi') answer.message+=' Verify the 4GB RAM variant.';
    return answer;
  } finally { URL.revokeObjectURL(url); report=()=>{}; }
}
