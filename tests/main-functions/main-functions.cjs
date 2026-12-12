const {chromium}=require('playwright'),{execFileSync}=require('child_process'),a=require('assert/strict'),fs=require('fs');
(async()=>{const b=await chromium.launch({channel:'msedge'}),p=await b.newPage();p.setDefaultTimeout(5000);
const env=process.env,base=env.URL,db=env.QADB;let token,A,B,ana,ben,cara,C;
const sql=q=>execFileSync(env.MYSQL_CLIENT,['-h127.0.0.1','-P'+env.MYSQL_TCP_PORT,'-u'+db,db,'-BN','-e',q],{encoding:'utf8'}).trim();
const val=q=>+sql(q);const receipts=()=>val('select count(*) from payment_transactions');
const post=(url,data)=>p.request.post(base+url,{form:{csrf_token:token,...data}});
const get=async url=>(await p.request.get(base+url)).text();
const room=(name,capacity)=>post('rooms/form.php',{room_name:name,capacity,billing_type:'per_occupant',monthly_price:1000});
const rid=n=>val("select id from rooms where room_name='"+n+"'");
const add=n=>post('boarders/form.php',{first_name:n,last_name:'Test',birthday:'2000-01-01',province_code:'098300000',city_code:'098301000',barangay_code:'098301001',contact_number:'09123456789',boarder_type:'student',email:'qa@example.test'});
const bid=n=>val("select id from boarders where full_name='"+n+" Test' and deleted_at is null");
const active=t=>val("select room_id from room_assignments where status='active' and boarder_id="+t);
const assign=(r,t)=>post('rooms/assign_renters.php',{room_id:r,'renter_ids[]':t});
const rooms=async id=>{await p.goto(base+'rooms/index.php');return p.locator('tr[data-record-source="room-'+id+'"]').innerText()};
const profile=t=>get('boarders/view.php?record_modal=1&id='+t);
const results=[];async function tc(id,note,f){try{await f();results.push({id,status:'Pass',actual:note})}catch(e){results.push({id,status:'Fail',actual:e.message.slice(0,400)})}fs.writeFileSync(env.OUTPUT,JSON.stringify(results,null,2));console.log(id,results.at(-1).status)}
const login=async pwd=>{await p.goto(base+'auth/login.php');await p.locator('#username').fill('qaadmin');await p.locator('#password').fill(pwd);await p.locator('button[type=submit]').click()};
await tc('MF-01','Generic credentials error shown; protected Rooms request redirected to login.',async()=>{await login('wrong');a.match(await p.locator('body').innerText(),/invalid username or password/i);await p.goto(base+'rooms/index.php');a.match(p.url(),/login.php/)});
await tc('MF-02','Administrator reached Rooms with a valid session.',async()=>{await login(env.QAPASS);await p.goto(base+'rooms/index.php');a.match(await p.title(),/Rooms/);token=await p.locator('[name=csrf_token]').first().inputValue()});
await tc('MF-03','Room A persisted at 1,000 per occupant, capacity one; listed as 1/1 available.',async()=>{await room('Test Room A',1);A=rid('Test Room A');a.ok(A);a.equal(sql('select concat(monthly_price,"/",billing_type,"/",capacity) from rooms where id='+A),'1000.00/per_occupant/1');a.match(await rooms(A),/1\/1 available/i)});
await tc('MF-04','Room B persisted with two spaces at 1,000 per occupant; 2/2 available.',async()=>{await room('Test Room B',2);B=rid('Test Room B');a.ok(B);a.match(await rooms(B),/2\/2 available/i);a.equal(sql('select concat(monthly_price,"/",billing_type) from rooms where id='+B),'1000.00/per_occupant')});
await tc('MF-05','Blank room name rejected; room count remained two.',async()=>{const h=await (await room('',1)).text();a.match(h,/room name.{0,25}(required|enter)|enter.{0,15}room name/i);a.equal(val('select count(*) from rooms'),2)});
await tc('MF-06','Ana’s profile contained her mobile number and Student classification; no active assignment.',async()=>{await add('Ana');ana=bid('Ana');a.ok(ana);const h=await profile(ana);a.match(h,/09123456789/);a.match(h,/Student/i);a.equal(active(ana),0)});
await tc('MF-07','Blank first name rejected; boarder count stayed at one.',async()=>{const h=await (await add('')).text();a.match(h,/first name.{0,25}required|required.{0,15}first name/i);a.equal(val('select count(*) from boarders'),1)});
await tc('MF-08','Searching for Ben returned one boarder, and his profile opened.',async()=>{await add('Ben');ben=bid('Ben');a.ok(ben);await p.goto(base+'boarders/index.php?q=Ben%20Test');a.equal(await p.locator('tbody tr:visible').count(),1);a.match(await p.locator('tbody tr:visible').innerText(),/Ben Test/);a.match(await profile(ben),/Ben Test/)});
await tc('MF-09','Ana occupied A, the room showed Full, and the profile identified Room A.',async()=>{await assign(A,ana);const h=await rooms(A);a.match(h,/Ana Test/);a.match(h,/Full/);a.match(await profile(ana),/Test Room A/);a.equal(active(ana),A)});
await tc('MF-10','Attempt to add Ben to full Room A left Ben unassigned and Ana the sole occupant.',async()=>{await assign(A,ben);a.equal(active(ben),0);a.equal(active(ana),A);a.equal(val("select count(*) from room_assignments where status='active' and room_id="+A),1)});
await tc('MF-11','Ben appeared in B and availability changed to 1/2.',async()=>{await assign(B,ben);const h=await rooms(B);a.match(h,/Ben Test/);a.match(h,/1\/2 available/i)});
const form=()=>p.locator('dialog[open] [data-ledger-payment]');const openBill=async()=>{await p.goto(base+'payments/index.php?tenant='+ana);await p.locator('[data-collect-bill]').first().click()};
await tc('MF-12','Modal showed the payer, room, period and 1,000 balance; no receipt was created.',async()=>{await openBill();const h=await p.locator('dialog[open]').innerText();a.match(h,/Ana Test/);a.match(h,/Test Room A/);a.match(h,/1,000.00/);a.ok((await p.locator('dialog[open] .ledger-bill-summary span').first().innerText()).match(/\d/));a.equal(receipts(),0)});
const confirm=async(amount,sel)=>{await openBill();await form().locator('[name=amount]').fill(amount);await form().locator('button').click();await p.locator(sel).click();if(sel.endsWith('confirm'))await p.waitForLoadState('load')};
const balance=async()=>await get('payments/index.php?tenant='+ana);
await tc('MF-13','Cancelling 400 left zero receipts and the balance at 1,000.',async()=>{await confirm('400','.swal2-cancel');a.equal(receipts(),0);a.match(await balance(),/Total outstanding <strong>₱1,000.00/)});
await tc('MF-14','A single 400 receipt was recorded against Ana’s Room A bill; reopened balance was 600.',async()=>{await confirm('400','.swal2-confirm');a.match(await balance(),/Total outstanding <strong>₱600.00/);a.equal(sql('select concat(t.amount,"/",p.boarder_id,"/",p.room_id) from payment_transactions t join payments p on p.id=t.payment_id'),'400.00/'+ana+'/'+A)});
await tc('MF-15','Final payment cleared Ana’s outstanding bill; two receipts of 400 and 600 were retained.',async()=>{await confirm('600','.swal2-confirm');a.match(await balance(),/No outstanding bills/);a.equal(sql('select group_concat(amount order by id) from payment_transactions'),'400.00,600.00');const h=await get('payments/index.php?tenant='+ana+'&tab=history');a.match(h,/400.00/);a.match(h,/600.00/)});
await tc('UI-02','View balance opened the advance form with a dated coverage period. A 1,000 advance appeared in history.',async()=>{
 await visit('boarders/index.php?q=Ana');await p.locator('tbody tr:visible').first().locator('button[popovertarget]').click();
 await p.locator('a[href*="tenant='+ana+'"]:visible').first().click();await p.waitForTimeout(500);const view=p.frames().find(frame=>frame.url().includes('payments/index.php'));await view.locator('[data-boarder-advance]').click();
 const f=view.locator('[data-payment-form]');await f.locator('[name=amount]').fill('1000');a.match(await f.getAttribute('data-payment-coverage'),/\d{4}.+\d{4}/);
 await f.locator('button').click();await view.locator('.swal2-confirm').click();await p.waitForTimeout(800);
 a.equal(receipts(),3);a.match(await get('payments/index.php?tenant='+ana+'&tab=history'),/Advance payment/);
});
const transfer=async(ok)=>{await p.goto(base+'boarders/view.php?id='+ana+'&record_modal=1&manage_room=1');await p.getByText('Browse Rooms',{exact:true}).first().click();await p.locator('[data-select-room="'+B+'"]').click();if(!await p.locator('[data-confirm-room-transfer]').isVisible())await p.locator('#save-room-button').click();await p.locator(ok?'[data-confirm-room-transfer]':'[data-cancel-room-transfer]').click();};
await tc('MF-16','Cancelled transfer left Ana in full A and B at 1/2 available.',async()=>{await transfer(false);a.equal(active(ana),A);a.match(await rooms(A),/Full/);a.match(await rooms(B),/1\/2 available/i)});
await tc('MF-17','Confirmed transfer moved Ana to B; A showed 1/1 available and B showed both names and Full.',async()=>{await transfer(true);await p.waitForTimeout(350);a.equal(active(ana),B);a.match(await rooms(A),/1\/1 available/i);const h=await rooms(B);for(const v of ['Ana Test','Ben Test','Full'])a.ok(h.includes(v))});
await tc('MF-18','Cancelled deletion left Cara searchable and her profile accessible.',async()=>{await add('Cara');cara=bid('Cara');a.ok(cara);await p.goto(base+'boarders/index.php?q=Cara');const row=p.locator('tbody tr:visible').first();await row.locator('button[popovertarget]').click();await row.locator('form[data-delete-boarder] button').click();await p.locator('.swal2-cancel').click();a.equal(bid('Cara'),cara);a.match(await profile(cara),/Cara Test/)});
await tc('MF-19','Authenticated deletion removed Cara from the active list and name search.',async()=>{a.ok(cara);await post('boarders/delete.php',{boarder_id:cara,confirm_password:env.QAPASS});a.equal(bid('Cara'),0);await p.goto(base+'boarders/index.php?q=Cara');a.doesNotMatch(await p.locator('tbody').first().innerText(),/Cara Test/)});
await tc('MF-20','Unused Room C was deleted; Rooms A and B remained listed.',async()=>{await room('Test Room C',1);C=rid('Test Room C');a.ok(C);await post('rooms/delete.php',{room_id:C,confirm_password:env.QAPASS});a.equal(rid('Test Room C'),0);await p.goto(base+'rooms/index.php');const h=await p.locator('tbody').first().innerText();for(const v of ['Test Room A','Test Room B'])a.ok(h.includes(v));a.doesNotMatch(h,/Test Room C/)});
async function visit(path){await p.goto(base+path);return p.locator('body').innerText()}
await tc('UI-01','With unpaid rent, a search that hid all bills did not enable an advance.',async()=>{
 await visit('payments/index.php?tenant='+ben+'&q=nomatch');a.equal(await p.locator('[data-boarder-advance]').count(),0);a.match(await get('payments/index.php?tenant='+ben),/data-collect-bill/);
});
await tc('UI-03','Moving Ana out without a refund ended her assignment and retained the receipts.',async()=>{
 await visit('boarders/index.php?q=Ana');await p.locator('tbody tr:visible').first().locator('button[popovertarget]').click();
 const before=receipts();await p.locator('[data-boarder-moveout="'+ana+'"]:visible').click();await p.locator('[name=refund_payment]:visible').waitFor();await p.locator('#boarder-moveout-dialog button[type=submit]').click();await p.locator('.swal2-container input[type=password]:visible').fill(env.QAPASS);await p.locator('.swal2-confirm').click();await p.waitForTimeout(750);
 a.equal(active(ana),0);a.equal(val('select sum(refunded_amount) from payment_transactions'),0);a.equal(receipts(),before);
});
for(const [i,action] of ['accept','reject'].entries()){
 await tc('UI-0'+(4+i),'The '+action+' decision was cancelled without changing the request. Confirmation saved the decision and the correct occupancy.',async()=>{
 await room('Guest'+i,1);const id=rid('Guest'+i);
 sql("insert into bookings(full_name,first_name,last_name,birthday,contact_number,email,address,boarder_type,room_id,number_of_occupants,intended_move_in_date,status) values ('Guest"+i+" Test','Guest"+i+"','Test','2000-01-01','09123456789','guest"+i+"@example.test','Test','student',"+id+",1,curdate(),'pending')");
 await visit('bookings/index.php?q=Guest'+i);const btn=p.locator('button[value="'+action+'"]:visible').first();
 const status=()=>sql('select status from bookings where room_id='+id);
 await btn.click();await p.locator('.swal2-title').waitFor();fs.appendFileSync(env.OUTPUT+'.prompts',await p.locator('.swal2-title').innerText());await p.locator('.swal2-cancel').click();a.equal(status(),'pending');await btn.click();await p.locator('.swal2-confirm').click();await p.waitForTimeout(700);a.equal(status(),i?'rejected':'checked_in');a.equal(val("select count(*) from room_assignments where status='active' and room_id="+id),1-i);
 });
}
await tc('UI-06','The boarder list and room list fit a 390-pixel phone viewport. Ben appeared in both views.',async()=>{
 await p.setViewportSize({width:390,height:844});for(const path of ['rooms/index.php','boarders/index.php']){a.match(await visit(path),/Ben Test/);a.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))}
});
await tc('UI-07','The current month CSV included Ana and excluded Ben for the Ana search.',async()=>{
 const response=await p.request.get(base+'dashboard.php?range=this_month&q=Ana&export=csv');a.match(response.headers()['content-type'],/csv/);const csv=await response.text();a.match(csv,/Ana Test/);a.doesNotMatch(csv,/Ben Test/);
});
await p.setViewportSize({width:1280,height:820});
const checkPage=(id,note,url,re)=>tc('UI-'+id,note,async()=>a.match(await visit(url),re));
await checkPage('08','Help displayed the system guide.','help.php',/System guide/i);
await checkPage('09','Activity Logs identified the administrator and displayed recorded actions.','admin/audits/index.php',/System Administrator[\s\S]*(Created|Updated|Assigned|Deleted|Payment Recorded)/i);
await checkPage('10','The staff list showed the test administrator.','admin/users/index.php',/qaadmin/i);
await checkPage('11','The dashboard showed monthly revenue.','dashboard.php',/Monthly revenue/i);
await checkPage('12','The sales table displayed an export control.','dashboard.php',/Export CSV/i);
await checkPage('13','A room search returned Test Room B.','rooms/index.php?q=Test%20Room%20B',/Test Room B/);
await tc('UI-14','A nonexistent boarder search excluded Ben.',async()=>a.doesNotMatch(await visit('boarders/index.php?q=zzzz9999'),/Ben Test/));
await checkPage('15','A search for an unknown payment displayed the empty state.','payments/index.php?q=zzzz9999',/No matching results/i);
await checkPage('16','An unknown booking reference returned an empty list.','bookings/index.php?q=zzzz9999',/No booking requests/i);
await tc('UI-17','Publishing vacant Room A made it visible to visitors.',async()=>{await post('rooms/publication.php',{room_id:A,published:1});a.match(await visit('booking/index.php'),/Test Room A/)});
await tc('UI-18','Unpublishing Room A removed it from the public list.',async()=>{await post('rooms/publication.php',{room_id:A,published:0});a.equal(val('select is_published from rooms where id='+A),0);a.doesNotMatch(await visit('booking/index.php'),/Test Room A/)});
await tc('UI-19','A full room could not be published.',async()=>{const id=rid('Guest0');a.ok(id&&val('select count(*) from room_assignments where room_id='+id));await post('rooms/publication.php',{room_id:id,published:1});a.equal(val('select is_published from rooms where id='+id),0)});
for(const [i,path] of ['boarders/index.php','payments/index.php','admin/users/index.php','admin/audits/index.php'].entries()){
 await tc('UI-'+(20+i),'Signed-out access to '+path+' redirected to sign-in.',async()=>{const guest=await b.newPage();try{await guest.goto(base+path);a.match(guest.url(),/login.php/)}finally{await guest.close()}});
}
await p.setViewportSize({width:1280,height:820});
const account={name:'Restricted Tester',username:'limitedqa',role:'staff','permissions[]':'manage_rooms',password:env.QAPASS,confirm_password:env.QAPASS};
const uid=()=>val("select id from users where username='limitedqa'");
const staff=await b.newPage();staff.setDefaultTimeout(4000);
async function sign(page,user){await page.goto(base+'auth/login.php');await page.fill('#username',user);await page.fill('#password',env.QAPASS);await page.click('button[type=submit]');await page.goto(base+'rooms/index.php');}
await tc('FR1','Created a rooms-only staff account and signed in.',async()=>{await post('admin/users/create.php',account);a.ok(uid());a.deepEqual(JSON.parse(sql('select permissions from users where id='+uid())),['manage_rooms']);await sign(staff,'limitedqa');a.match(await staff.title(),/Rooms/)});
await tc('FR10','Staff could view rooms but not boarders, bookings or payments.',async()=>{a.match(await staff.title(),/Rooms/);const codes=[];for(let x of ['boarders','bookings','payments']){let res=await staff.request.get(base+x+'/index.php');codes.push([x,res.status(),(await res.text()).includes('Ben Test')])}fs.writeFileSync(env.OUTPUT+'.roles',JSON.stringify(codes));a.ok(codes.every(c=>c[1]===403))});
await tc('NFR2','Unauthorized read and write denied.',async()=>{const t=await staff.locator('[name=csrf_token]').first().inputValue();a.equal((await staff.request.get(base+'admin/users/index.php')).status(),403);a.equal((await staff.request.post(base+'admin/users/create.php',{form:{...account,username:'invalidqa',csrf_token:t}})).status(),403);a.equal(val("select count(*) from users where username='invalidqa'"),0)});
await tc('NFR10','Hash verified, credentials absent from list and edit screen.',async()=>{a.ok(uid());const hash=sql('select password from users where id='+uid());a.ok(hash.startsWith('$'));a.equal(execFileSync(env.PHP_BINARY,['-r','echo password_verify(getenv("QAPASS"),trim(stream_get_contents(STDIN))) ? 1 : 0;'],{input:hash,encoding:'utf8'}),'1');for(const path of ['index.php','form.php?id='+uid()]){const h=await get('admin/users/'+path);a.ok(!h.includes(hash)&&!h.includes(env.QAPASS))}});
await tc('FR2','Edit, deletion and deactivation',async()=>{await post('admin/users/create.php',{...account,username:'deleteqa'});let id=val("select id from users where username='deleteqa'");a.ok(id);await post('admin/users/action.php',{action:'delete',id,confirm_password:env.QAPASS});a.equal(val('select count(*) from users where id='+id),0);await post('admin/users/form.php?id='+uid(),{...account,name:'Changed Tester',status:'inactive'});a.equal(sql('select name from users where id='+uid()),'Changed Tester');a.equal(sql('select status from users where id='+uid()),'inactive')});
const profileData={first_name:'Lina',last_name:'Test',birthday:'2000-01-01',province_code:'098300000',city_code:'098301000',barangay_code:'098301001',contact_number:'09124567890',boarder_type:'student',address_line:'Oak Street',father_first_name:'Tom',father_last_name:'Test',mother_first_name:'May',mother_last_name:'Test'};
await tc('DEL-HISTORY','Deletion retained logged activity and blocked editing and access.',async()=>{
 const id=uid(), count=()=>val('select count(*) from audit_logs where user_id='+id);
 const before=count();a.ok(before>0);
 await post('admin/users/form.php?id='+id,{...account,status:'active'});
 await post('admin/users/action.php',{action:'delete',id,confirm_password:env.QAPASS});
 a.equal(uid(),0);a.equal(count(),before);
 a.equal(sql("select status from users where id="+id),'inactive');
 a.ok(!(await get('admin/users/index.php')).includes('Restricted Tester'));
 await post('admin/users/form.php?id='+id,{...account,status:'active'});
 a.equal(sql("select status from users where id="+id),'inactive');
 await post('admin/users/create.php',account);a.ok(uid()>id);
});
await tc('FR4','Edited contact, address, classification and parent names.',async()=>{await add('Lina');let id=bid('Lina');a.ok(id);for(const section of ['contact','address','occupation','parents'])await post('boarders/form.php?id='+id+'&section='+section,{...profileData,boarder_type:'working',occupation:'Teacher'});a.equal(sql("select concat_ws('/',contact_number,address_line,boarder_type,father_first_name,mother_first_name) from boarders where id="+id),'09124567890/Oak Street/working/Tom/May');a.match(await visit('boarders/index.php?q=Lina'),/Lina Test/)});
await tc('FR5','Checked both dated stays.',async()=>{a.equal(val("select count(distinct room_id) from room_assignments where boarder_id="+ana+" and status='ended' and move_out_date>=assigned_at"),2)});
await tc('FR8','Submitted a public request and found one pending record.',async()=>{await room('Public',1);let id=rid('Public');await post('rooms/publication.php',{room_id:id,published:1});let guest=await b.newPage();guest.setDefaultTimeout(3000);await guest.goto(base+'booking/index.php?reserve=1&room_id='+id);let t=await guest.locator('[name=csrf_token]').first().inputValue();await guest.request.post(base+'booking/index.php',{form:{...profileData,first_name:'Public',room_id:id,csrf_token:t}});a.equal(val("select count(*) from bookings where status='pending' and room_id="+id),1);a.match(await visit('bookings/index.php'),/Public Test/);await guest.close()});
const stay=id=>val("select id from room_assignments where status='active' and boarder_id="+id);
async function setup(name,type,n){await post('rooms/form.php',{room_name:name,monthly_price:1000,billing_type:type,capacity:n});let id=rid(name);a.ok(id);let people=[];for(let suffix of ['One','Two'].slice(0,n)){await add(name+suffix);let person=bid(name+suffix);a.ok(person);await assign(id,person);a.equal(active(person),id);people.push(person)}await get('payments/index.php');return [id,...people]}
async function pay(id){await visit('payments/index.php?tenant='+id);await p.locator('[data-collect-bill]').first().click();await form().locator('[name=amount]').fill('1000');await form().locator('button').click();await p.locator('.swal2-confirm').click();await p.waitForTimeout(600);a.match(await get('payments/index.php?tenant='+id),/No outstanding bills/)}
await tc('FR6','Shared settlement cleared both balances. Individual billing retained the other balance.',async()=>{for(const [name,type] of [['Shared','per_room'],['Single','per_occupant']]){let [id,x,y]=await setup(name,type,2);await pay(x);a.match(await get('payments/index.php?tenant='+y),name==='Shared'?/No outstanding bills/:/data-collect-bill/)}});
await tc('FR12','Custom rate stored on both assignments, room rates unchanged.',async()=>{for(const [name,type] of [['Lower','per_room'],['Solo','per_occupant']]){let [id,x]=await setup(name,type,1);await post('boarders/room_action.php',{action:'set_tenant_rent',boarder_id:x,assignment_id:stay(x),tenant_rent:700});a.equal(val('select monthly_rent from room_assignments where id='+stay(x)),700);a.equal(val('select monthly_price from rooms where id='+id),1000);a.equal(val('select amount from payments where boarder_id='+x+' limit 1'),1000)}});
await tc('FR11','Two temporary assignments resolved to return and stay.',async()=>{let [id,x,y]=await setup('Origin','per_occupant',2);await room('Host',2);const dest=rid('Host'),save=data=>post('rooms/form.php?id='+id,{room_name:'Origin',monthly_price:1000,capacity:2,billing_type:'per_occupant',...data});await save({under_maintenance:1,['maintenance_plan['+stay(x)+']']:dest,['maintenance_plan['+stay(y)+']']:dest});a.equal(active(x),dest);a.equal(active(y),dest);await save({['maintenance_finish['+stay(x)+']']:'return',['maintenance_finish['+stay(y)+']']:'stay'});a.equal(active(x),id);a.equal(active(y),dest);a.equal(val('select count(*) from room_assignments where temporary_from_room_id='+id+" and status='active'"),0)});
await tc('FR14','Confirmed refund returned 1000.',async()=>{let [id,x]=await setup('Refund','per_occupant',1);await pay(x);await post('boarders/room_action.php',{action:'end',boarder_id:x,refund_payment:1,refund_quote:100000,confirm_password:env.QAPASS});a.equal(active(x),0);a.equal(val('select sum(refunded_amount) from payment_transactions t join payments p on p.id=t.payment_id where p.boarder_id='+x),1000)});
await tc('FR7','Overdue balance retained on departure.',async()=>{let [id,x]=await setup('Late','per_occupant',1);sql("update room_assignments set assigned_at=curdate()-interval 35 day where boarder_id="+x+";update boarders set billing_start_date=curdate()-interval 35 day where id="+x+";update payments set billing_cycle_start=curdate()-interval 35 day,payment_month=curdate()-interval 5 day,due_date=curdate()-interval 5 day where boarder_id="+x);let path='payments/index.php?tenant='+x;a.match(await visit(path),/5 days/i);await post('boarders/room_action.php',{action:'end',boarder_id:x,override_unpaid:1,confirm_password:env.QAPASS});a.equal(active(x),0);a.match(await visit(path),/1,000.00/)});
const times=[];await tc('NFR3','Local page timings',async()=>{for(let name of ['rooms','boarders','bookings','payments'])for(let i=0;i<3;i++){let start=Date.now();await visit(name+'/index.php');await p.locator('table:visible').first().waitFor();times.push(Date.now()-start)}a.ok(Math.max(...times)<3000)});fs.writeFileSync(env.OUTPUT+'.times',JSON.stringify(times));
await tc('NFR5','Two concurrent submissions for one vacancy.',async()=>{await room('Race',1);await add('Left');await add('Right');let id=rid('Race');let second=await b.newPage();await sign(second,'qaadmin');let csrf=await second.locator('[name=csrf_token]').first().inputValue();await Promise.all([assign(id,bid('Left')),second.request.post(env.SECOND+'rooms/assign_renters.php',{form:{csrf_token:csrf,room_id:id,'renter_ids[]':bid('Right')}})]);a.equal(val("select count(*) from room_assignments where status='active' and room_id="+id),1)});
await tc('NFR7','Booking and payment history after fresh sign-in.',async()=>{let fresh=await b.newPage();await sign(fresh,'qaadmin');await fresh.goto(base+'payments/index.php?tab=history');a.match(await fresh.locator('body').innerText(),/Ana Test/);for(let i of [0,1]){let id=val('select id from bookings where room_id='+rid('Guest'+i));await fresh.goto(base+'bookings/view.php?id='+id);a.match(await fresh.locator('body').innerText(),new RegExp('Guest'+i))}});
await tc('FR15','Filtered totals',async()=>{let res=await p.request.get(base+'dashboard.php?range=this_month&q=Refund&export=csv');const csv=await res.text();fs.writeFileSync(env.OUTPUT+'.sales',csv);a.match(csv,/RefundOne/);a.doesNotMatch(csv,/Ana Test/);a.match(csv,/1000\.00.*1000\.00.*0\.00/)});

await tc('NFR8','Mobile browser emulation',async()=>{
const phone=await b.newPage({viewport:{width:390,height:844},isMobile:true,hasTouch:true});phone.setDefaultTimeout(4000);await sign(phone,'qaadmin');
for(const url of ['rooms/index.php','boarders/index.php?q=Ben','payments/index.php?tenant='+ben]){await phone.goto(base+url);a.ok(await phone.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))}
await phone.locator('[data-collect-bill]:visible').first().click();await phone.locator('dialog[open] [name=amount]').fill('100');await phone.locator('dialog[open] [data-ledger-payment] button').click();await phone.locator('.swal2-confirm').click();await phone.waitForTimeout(700);a.match(await get('payments/index.php?tenant='+ben),/900.00/);
});
await b.close()})().catch(e=>{console.error(e);process.exit(1)});
