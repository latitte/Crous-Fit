// Tests du client HTTP et des règles de planning, sans navigateur ni dépendance.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const load = name => import('data:text/javascript;base64,' + Buffer.from(fs.readFileSync(path.join(__dirname, '..', name))).toString('base64'));
(async () => {
  const values = new Map();
  global.localStorage = {getItem:k=>values.get(k)??null,setItem:(k,v)=>values.set(k,v),removeItem:k=>values.delete(k)};
  const {api,storeToken,getStoredToken,ApiError} = await load('api.js');
  storeToken('test-token'); assert.equal(getStoredToken(),'test-token');
  let request;
  global.fetch = async (url,options) => {request={url,...options};return {ok:true,status:200,json:async()=>({credits:40})};};
  assert.deepEqual(await api('/wallet/topup',{method:'POST',body:{credits:30}}),{credits:40});
  assert.equal(request.url,'/api/wallet/topup');
  assert.equal(request.headers.Authorization,'Bearer test-token');
  assert.equal(request.body,'{"credits":30}');
  global.fetch=async()=>({ok:false,status:403,json:async()=>({message:'Interdit',code:'FORBIDDEN'})});
  await assert.rejects(api('/wallet'), e=>e instanceof ApiError&&e.status===403&&e.code==='FORBIDDEN');
  global.fetch=async()=>{throw new Error('offline');};
  await assert.rejects(api('/wallet'),e=>e.status===0);
  global.fetch=async()=>({ok:true,status:204});assert.equal(await api('/x'),null);
  storeToken(null);assert.equal(getStoredToken(),null);
  const {availableDurations} = await load('utils/planning.js');
  assert.deepEqual(availableDurations([{status:'free'},{status:'free'},{status:'reserved'},{status:'free'}],0),[30,60]);
  assert.deepEqual(availableDurations(Array(12).fill({status:'free'}),0),[30,60,90,120,150,180,210,240]);
  assert.deepEqual(availableDurations([{status:'closed'}],0),[]);
  console.log('12 assertions frontend réussies (JWT, fetch, erreurs, durées).');
})().catch(e=>{console.error(e);process.exit(1);});
