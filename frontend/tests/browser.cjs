
/* Functional browser test with deterministic v2 API fixtures; no backend/data writes. */
let chromium;try{({chromium}=require('playwright'));}catch{({chromium}=require(process.env.PLAYWRIGHT_MODULE||'/usr/lib/node_modules/openclaw/node_modules/playwright-core'));}
const http=require('node:http'), fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'), calls=[],errors=[];
let role='student', reservations=[],credits=10,subscription=null,opening=[],closures=[];
const future=new Date(Date.now()+7*864e5).toISOString().slice(0,10);
const start=future+'T10:00:00+01:00',end=future+'T10:30:00+01:00';
const facility={id:1,name:'Tennis du campus',sport:'tennis',location:'Campus',capacity:4,creditCost:1,description:'Un terrain pour tous.',amenities:'Vestiaires',openingHours:[]};
const wallet=()=>({credits,points:5,loyaltyLevel:'Bronze',activeSubscription:subscription,plans:[{code:'essentiel',name:'Essentiel',description:'Pour découvrir',credits:10,price:5}],history:[{label:'Bienvenue',amount:10,createdAt:start}]});
const server=http.createServer(async(req,res)=>{
 const url=new URL(req.url,'http://localhost'),p=url.pathname;
 if(p.startsWith('/api/')){
  let raw='';for await(const chunk of req)raw+=chunk;
  const body=raw?JSON.parse(raw):null;calls.push({p,method:req.method,body,auth:req.headers.authorization});
  let result;
  if(p==='/api/auth/login'||p==='/api/auth/register')result={accessToken:'fixture-token',user:{name:'Étudiant Test',role}};
  else if(p==='/api/auth/me')result={id:1,name:'Étudiant Test',role};
  else if(p==='/api/facilities/sports')result=['tennis'];
  else if(p==='/api/facilities')result=[facility];
  else if(p==='/api/facilities/1')result={...facility,openingHours:opening};
  else if(p.endsWith('/planning')){const date=url.searchParams.get('date');result={slots:Array.from({length:6},(_,i)=>({start:date+'T'+String(10+Math.floor(i/2)).padStart(2,'0')+':'+(i%2?'30':'00')+':00+01:00',status:'free'}))};}
  else if(p==='/api/reservations/me')result={upcoming:reservations,past:[]};
  else if(p==='/api/reservations/stats')result={totals:{reservations:1,hours:1,activeStudents:1,upcoming:1,cancellationRate:0,averageMinutes:60},byFacility:[{facilityName:facility.name,hours:1}],byHour:[{hour:10,count:1}],byWeekday:[{weekday:1,count:1}],topStudents:[{userName:'Test',reservations:1}]};
  else if(p==='/api/reservations'&&req.method==='POST'){result={id:1,...body,facilityName:facility.name,status:'confirmed',userName:'Test'};reservations.push(result);}
  else if(p==='/api/reservations')result=reservations;
  else if(p==='/api/reservations/1'&&req.method==='PATCH'){Object.assign(reservations[0],body);result=reservations[0];}
  else if(p==='/api/reservations/1'&&req.method==='DELETE'){reservations=[];result=null;}
  else if(p==='/api/wallet/topup'){credits+=body.credits;result=wallet();}
  else if(p==='/api/wallet/subscribe'){subscription={plan:body.planCode,endsAt:end};result=wallet();}
  else if(p==='/api/wallet')result=wallet();
  else if(p.endsWith('/opening-hours')&&req.method==='POST'){opening.push({id:1,...body});result=opening[0];}
  else if(p.endsWith('/opening-hours/1')){opening=[];result=null;}
  else if(p.endsWith('/closures')&&req.method==='POST'){closures.push({id:1,...body});result=closures[0];}
  else if(p.endsWith('/closures/1')){closures=[];result=null;}
  else if(p.endsWith('/closures'))result=closures;
  else {res.writeHead(404,{'Content-Type':'application/json'});res.end(JSON.stringify({message:'Not mocked '+p}));return;}
  res.writeHead(200,{'Content-Type':'application/json'});res.end(JSON.stringify(result));return;
 }
 const file=path.join(root,p==='/'?'index.html':p);
 if(!file.startsWith(root)||!fs.existsSync(file)){res.writeHead(404);res.end();return;}
 res.writeHead(200,{'Content-Type':file.endsWith('.js')?'text/javascript':file.endsWith('.css')?'text/css':file.endsWith('.html')?'text/html':'application/octet-stream'});fs.createReadStream(file).pipe(res);
});
(async()=>{let browser,context;try{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const base='http://127.0.0.1:'+server.address().port;
 browser=process.env.CROUS_TEST_CDP ? await chromium.connectOverCDP(process.env.CROUS_TEST_CDP) : await chromium.launch({executablePath:'/usr/bin/chromium',headless:true,args:['--no-sandbox','--disable-gpu','--single-process','--no-zygote','--disable-dev-shm-usage','--disable-software-rasterizer','--disable-extensions','--disable-background-networking','--disable-default-apps','--no-first-run','--num-raster-threads=1','--js-flags=--max-old-space-size=32']});
 context=await browser.newContext();const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
 const go=async p=>{await page.goto(base+p);await page.waitForLoadState('networkidle');};
 await go('/installations.html');assert.match(page.url(),/connexion.html/);
 await page.locator('[name=email]').fill('test@example.com');await page.locator('[name=password]').fill('password123');await page.locator('[data-cy=login-submit]').click();await page.waitForURL('**/installations.html');await page.locator('[data-cy=facility-card]').waitFor();
 await page.getByText('Détails',{exact:true}).click();await page.locator('[data-cy=go-planning]').waitFor();await page.locator('[data-cy=go-planning]').click();await page.locator('#date').fill(future);await page.locator('#date').dispatchEvent('change');await page.waitForLoadState('networkidle');
 await page.locator('[data-slot-index="0"]').click();await page.locator('[data-cy=confirm-booking]').click();await page.locator('.alert.success').waitFor();assert.equal(reservations.length,1);assert.equal(calls.find(c=>c.method==='POST'&&c.p==='/api/reservations').body.facilityId,1);
 await page.locator('#week-mode').click();await page.locator('.week-day').first().waitFor();assert.equal(await page.locator('.week-day').count(),7);
 await go('/mes-reservations.html');await page.locator('[data-edit]').click();await page.locator('[data-edit-slot="1"]').click();await page.locator('#edit-save').click();await page.locator('.alert.success').waitFor();assert.ok(calls.some(c=>c.method==='PATCH'));
 await page.locator('[data-cancel]').click();await page.locator('#confirm-cancel').click();await page.locator('.alert.success').waitFor();assert.equal(reservations.length,0);
 await go('/portefeuille.html');await page.locator('[data-topup="5"]').click();await page.locator('.alert.success').waitFor();assert.equal(credits,15);await page.locator('[data-subscribe]').click();await page.locator('#confirm-subscription').click();await page.locator('.active-sub').waitFor();assert.equal(subscription.plan,'essentiel');
 await go('/gestion.html');assert.match(page.url(),/installations.html/);
 role='staff';await go('/gestion.html');await page.locator('#opening-form button').click();await page.locator('[data-remove-hour]').waitFor();assert.equal(opening.length,1);await page.locator('[data-remove-hour]').click();await page.waitForLoadState('networkidle');assert.equal(opening.length,0);
 await page.locator('[name=reason]').fill('Maintenance');await page.locator('#closure-form button').click();await page.locator('[data-remove-closure]').waitFor();assert.equal(closures.length,1);await page.locator('[data-remove-closure]').click();await page.locator('#confirm-remove-closure').click();await page.locator('.alert.success').waitFor();assert.equal(closures.length,0);
 await go('/tableau-de-bord.html');assert.equal(await page.locator('.kpi').count(),6);await page.locator('[data-calendar-mode=week]').click();await page.locator('.week-day').first().waitFor();
 await page.setViewportSize({width:390,height:844});await go('/installations.html');assert.equal(await page.locator('.tabbar').isVisible(),true);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth));
 await go('/signup.html');assert.equal(await page.locator('[name=name]').isVisible(),true);await page.locator('[name=name]').fill('Nouveau Compte');await page.locator('[name=email]').fill('new@example.com');await page.locator('[name=password]').fill('password123');await page.locator('[data-cy=login-submit]').click();await page.waitForURL('**/installations.html');assert.ok(calls.some(c=>c.p==='/api/auth/register'));
 assert.deepEqual(errors,[]);assert.ok(calls.filter(c=>!c.p.includes('/auth/login')&&!c.p.includes('/auth/register')).every(c=>c.auth==='Bearer fixture-token'));
 console.log('PASS: auth guard/login/signup, facilities/detail, daily/weekly planning, booking, edit/cancel, wallet/topup/subscription, role guard, staff opening hours/closures, stats/calendar, mobile navigation, JWT headers; no browser JS errors.');
 }finally{await context?.close();if(process.env.CROUS_TEST_CDP)browser?._connection.close();else await browser?.close();server.closeAllConnections();server.close();}})().then(()=>process.exit(0)).catch(e=>{console.error(e);process.exit(1);});
