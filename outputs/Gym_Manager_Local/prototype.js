"use strict";

const workspace = document.querySelector("#workspace");
const rolePicker = document.querySelector("#preview-role");
const toast = document.querySelector("#toast");
const roles = {public:"زائر",member:"عضو",trainer:"مدرّب",owner:"صاحب النادي",admin:"مشرف المنصة"};
const nav = {
  public:[["home","الرئيسية"],["clubs","النوادي"],["about","من نحن"]],
  member:[["dashboard","لوحة العضو","⌂"],["clubs","تصفّح النوادي","▤"],["nearby","النوادي القريبة","⌖"],["bookings","حجوزاتي","▦"],["plans","الباقات","◈"],["subscription","اشتراكي","▣"],["payments","مدفوعاتي","≡"],["attendance","الحضور بالرمز","▧"],["alerts","التنبيهات","◔"],["calories","حاسبة السعرات","◉"],["assistant","المساعد","◌"],["profile","الملف الشخصي","○"]],
  trainer:[["dashboard","لوحة المدرّب","⌂"],["schedule","جدول التدريب","▦"],["assigned","الأعضاء المسندون","◉"]],
  owner:[["dashboard","لوحة صاحب النادي","⌂"],["club","إدارة النادي","⌖"],["members","إدارة الأعضاء","◉"],["bookings","إدارة الحجوزات","▦"],["plans","إدارة الباقات","◈"],["subscriptions","الاشتراكات","▣"],["payments","المدفوعات","≡"],["scan","مسح رمز الحضور","▧"],["attendance","سجل الحضور","☷"],["trainers","المدرّبون والتكليفات","○"]],
  admin:[["dashboard","لوحة المشرف","⌂"],["users","إدارة المستخدمين","◉"],["clubs","إدارة النوادي","▤"]]
};
const venues = [
  {id:"peak",name:"نادي القمة الرياضي",district:"حي الياسمين",rating:"4.8",activity:"لياقة وحديد",distance:"1.2",intro:"صالة لياقة وأوزان حرة مع مدرّبين معتمدين."},
  {id:"balance",name:"استوديو توازن",district:"حي الملقا",rating:"4.6",activity:"حصص جماعية",distance:"2.8",intro:"مساحة لليوغا والحركة مع حصص جماعية."},
  {id:"challenge",name:"نادي التحدي",district:"حي النرجس",rating:"4.7",activity:"ملاكمة",distance:"3.5",intro:"تمارين ملاكمة ولياقة لمختلف المستويات."}
];
const questions = [
  ["كيف أشترك في باقة؟","اختر الباقة ثم راجع السعر والمدة. بعد تأكيد الدفع ستظهر حالة اشتراكك في صفحة اشتراكي."],
  ["كيف أحجز زيارة؟","افتح صفحة النادي، اختر النشاط والموعد، ثم راجع الحالة في حجوزاتي."],
  ["كيف أسجل حضوري؟","افتح رمز الحضور في لوحة العضو واعرضه على صاحب النادي أثناء دخولك."],
  ["كيف أبدأ نشاطي الرياضي؟","ابدأ بنشاط يناسب قدرتك الحالية، وزد الجهد تدريجيًا. اسأل مدرب النادي عن خطة مناسبة لأهدافك."],
  ["ماذا تعني السعرات اليومية؟","هي تقدير للطاقة اللازمة للمحافظة على الوزن بناءً على بياناتك ونشاطك. تعرضها الحاسبة لأغراض إرشادية."]
];
const slotOptions = [
  {id:"s1",label:"الثلاثاء · 6:00 مساءً",activity:"تمرين لياقة"},
  {id:"s2",label:"الأربعاء · 7:30 مساءً",activity:"تدريب شخصي"},
  {id:"s3",label:"الخميس · 5:00 مساءً",activity:"تمرين قوة"}
];
const statusClass = {"نشط":"ok","ناجح":"ok","مؤكد":"ok","مكتمل":"ok","معتمد":"ok","منشورة":"ok","مقبول":"ok","قيد المراجعة":"warn","قيد التأكيد":"warn","بانتظار الدفع":"warn","مجدول":"warn","غير مقروء":"warn","فاشل":"bad","مرفوض":"bad","ملغى":"bad","معلّق":"bad","منتهٍ":"bad"};
const titles = {public:"",member:"مساحة العضو",trainer:"مساحة المدرّب",owner:"مساحة صاحب النادي",admin:"مساحة مشرف المنصة"};
const people = {member:"أحمد السالم",trainer:"سليم ناصر",owner:"خالد العتيبي",admin:"مشرف المنصة"};
const money = value => new Intl.NumberFormat("ar-SA").format(value) + " ر.س.";
const date = value => new Intl.DateTimeFormat("ar",{dateStyle:"medium"}).format(value);
const day = 86_400_000;
function venue(id) {
  const sample=venues.find(item=>item.id===id);
  if(id==="peak") return {...sample,name:state.clubProfile.name};
  if(sample) return sample;
  const item=state.clubRequests.find(record=>record.id===id);
  return item?{id,name:item.name,district:item.location.replace("الرياض، ",""),rating:"—",activity:"لياقة",distance:"—",intro:"نادي رياضي معتمد ضمن دليل Gym Manager."}:null;
}

function publishedClubs() {
  return state.clubRequests.filter(item=>item.status==="معتمد").map(item=>venue(item.id));
}
const escape = value => String(value ?? "").replace(/[&<>"']/g, character => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[character]));

function initialState() {
  return {
    plans:[
      {id:"P-01",club:"peak",name:"الباقة الشهرية",price:149,days:30,status:"منشورة",features:"دخول الصالة والأوزان الحرة"},
      {id:"P-02",club:"peak",name:"الباقة ربع السنوية",price:399,days:90,status:"منشورة",features:"دخول الصالة والحصص الجماعية"},
      {id:"P-03",club:"peak",name:"باقة نصف سنة",price:699,days:180,status:"منشورة",features:"دخول الصالة والحصص ومراجعة تدريبية"},
      {id:"P-04",club:"balance",name:"باقة الحصص الشهرية",price:179,days:30,status:"منشورة",features:"دخول الحصص الجماعية"},
      {id:"P-05",club:"challenge",name:"باقة الملاكمة الشهرية",price:159,days:30,status:"منشورة",features:"التمرين في صالة الملاكمة"}
    ],
    bookings:[{id:"B-01",club:"peak",name:"أحمد السالم",activity:"تمرين لياقة",slot:"الثلاثاء · 6:00 مساءً",status:"مؤكد"},{id:"B-02",club:"balance",name:"أحمد السالم",activity:"يوغا جماعية",slot:"الخميس · 5:00 مساءً",status:"قيد المراجعة"}],
    subscriptions:[{id:"S-01",club:"peak",name:"الباقة الشهرية",price:149,days:30,status:"نشط",start:Date.now()-23*day,end:Date.now()+7*day}],
    payments:[{id:"PAY-001",club:"peak",amount:149,status:"ناجح",name:"الباقة الشهرية",time:Date.now()-23*day}],
    attendance:[{id:"A-01",club:"peak",name:"أحمد السالم",time:Date.now()-day,status:"مقبول",reason:"دخول النادي"}],
    alerts:[{id:"N-01",title:"اشتراكك ينتهي خلال 7 أيام",body:"اشتراك الباقة الشهرية في نادي القمة الرياضي.",read:false}],
    clubRequests:[{id:"strength",name:"نادي القوة",owner:"ريم أحمد",location:"الرياض، حي العارض",status:"قيد المراجعة"},{id:"peak",name:"نادي القمة الرياضي",owner:"خالد العتيبي",location:"الرياض، حي الياسمين",status:"معتمد"},{id:"balance",name:"استوديو توازن",owner:"مالك الاستوديو",location:"الرياض، حي الملقا",status:"معتمد"},{id:"challenge",name:"نادي التحدي",owner:"مالك النادي",location:"الرياض، حي النرجس",status:"معتمد"}],
    users:[{id:"U-01",name:"أحمد السالم",role:"عضو",status:"نشط"},{id:"U-02",name:"خالد العتيبي",role:"صاحب النادي",status:"نشط"},{id:"U-03",name:"سليم ناصر",role:"مدرّب",status:"نشط"}],
    trainers:[{id:"T-01",name:"سليم ناصر",member:"أحمد السالم",session:"الثلاثاء · 6:00 مساءً",status:"نشط"}],
    profile:{name:"أحمد السالم",email:"member@example.com",phone:"",city:"الرياض"},
    clubProfile:{name:"نادي القمة الرياضي",location:"الرياض، حي الياسمين",hours:"الأحد–الخميس · 6 صباحًا–10 مساءً"},
    checkout:null, issued:null, scan:null, calorie:null, answer:null, search:"", district:"", selectedClub:"peak", editingPlan:null
  };
}

let state = initialState();
let current = ["public","home",""];
let toastTimer;

const link = (role,page,param="") => "#" + [role,page,param].filter(Boolean).join("/");
const button = (label,role,page,param="",style="primary") => '<a class="button '+style+'" href="'+link(role,page,param)+'">'+label+'</a>';
const action = (label,name,value="",style="ghost") => '<button type="button" class="button '+style+'" data-action="'+name+'" data-value="'+escape(value)+'">'+label+'</button>';
const badge = value => '<span class="badge '+(statusClass[value] || "")+'">'+escape(value)+'</span>';
const heading = (title, description="", extra="") => '<div class="page-heading"><div><h1>'+title+'</h1>'+(description?'<p>'+description+'</p>':'')+'</div>'+extra+'</div>';
const panel = (inside, cls="") => '<section class="panel '+cls+'">'+inside+'</section>';
const feedback = (value, color="") => '<p class="feedback '+color+'" role="status">'+escape(value)+'</p>';
const stats = (values) => '<div class="grid grid-3">'+values.map(([label,val])=>panel('<small>'+label+'</small><strong>'+val+'</strong>',"stat")).join("")+'</div>';
const definition = values => '<dl class="definition">'+values.map(([k,v])=>'<div><dt>'+k+'</dt><dd>'+v+'</dd></div>').join("")+'</dl>';
const mark = '<span aria-hidden="true" class="logo"><i></i></span><b dir="ltr">Gym <strong>Manager</strong></b>';
const field = (label, name, value="", type="text", attrs="required") => '<label class="field"><span>'+label+'</span><input name="'+name+'" type="'+type+'" value="'+escape(value)+'" '+attrs+'></label>';
const select = (label,name,options,selected="") => '<label class="field"><span>'+label+'</span><select name="'+name+'">'+options.map(([value,text])=>'<option value="'+escape(value)+'"'+(value===selected?' selected':'')+'>'+escape(text)+'</option>').join("")+'</select></label>';
const submit = label => '<button class="button primary" type="submit">'+label+'</button>';
const form = (name,content) => '<form class="stack" data-form="'+name+'">'+content+'</form>';
const empty = (title,detail,next="") => '<div class="empty"><h2>'+title+'</h2><p>'+detail+'</p>'+next+'</div>';

function dataTable(title, headers, rows, blank="لا توجد سجلات لعرضها.") {
  const cells = row => row.map((value,i)=>'<td data-label="'+headers[i]+'">'+value+'</td>').join("");
  const markup = rows.length ? '<table><thead><tr>'+headers.map(h=>'<th scope="col">'+h+'</th>').join("")+'</tr></thead><tbody>'+rows.map(row=>'<tr>'+cells(row)+'</tr>').join("")+'</tbody></table>' : empty("لا نتائج",blank);
  return panel('<div class="panel-title"><h2>'+title+'</h2></div>'+markup,"table-frame");
}

function notify(message) {
  toast.textContent = message;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.textContent = "", 4100);
}

function clubCards(clubs, role) {
  if (!clubs.length) return panel(empty("ما لقينا نوادي مطابقة","جرّب اسمًا آخر أو اختر جميع الأحياء."));
  return '<div class="grid grid-3">'+clubs.map(club=>panel('<div class="club-image '+club.id+'" aria-hidden="true"></div><div class="club-body"><div class="panel-title"><h3>'+escape(club.name)+'</h3><span class="accent">★ '+club.rating+'</span></div><p>'+escape(club.district)+' · '+club.activity+'</p><p>'+club.intro+'</p><div class="actions">'+button("التفاصيل",role,"club-detail",club.id,"ghost small")+'</div></div>',"club-card")).join("")+'</div>';
}

function pageClubs(role) {
  const clubs=publishedClubs();
  const filtered = clubs.filter(item=>(!state.search || item.name.includes(state.search)) && (!state.district || item.district===state.district));
  const filters = '<form class="search" data-form="search"><input aria-label="بحث باسم النادي" name="search" value="'+escape(state.search)+'" placeholder="بحث باسم النادي"><select aria-label="الحي" name="district"><option value="">جميع الأحياء</option>'+[...new Set(clubs.map(v=>v.district))].map(district=>'<option '+(district===state.district?'selected':'')+'>'+escape(district)+'</option>').join("")+'</select>'+submit("بحث")+'</form>';
  return heading("تصفّح النوادي","اختر نادٍ حسب المنطقة والنشاط.",role==="member"?button("النوادي القريبة",role,"nearby","","ghost"):"")+'<div class="stack">'+panel(filters)+clubCards(filtered,role)+'</div>';
}

function plansFor(club) {
  return state.plans.filter(plan=>plan.club===club && plan.status==="منشورة");
}

function planCards(club, role) {
  const plans = plansFor(club);
  if (!plans.length) return panel(empty("لا توجد باقات منشورة","راجع صفحة النادي للاطلاع على الخدمات المتاحة."));
  return '<div class="grid grid-3">'+plans.map(plan=>panel('<div class="stack"><h2>'+escape(plan.name)+'</h2><div class="price">'+money(plan.price)+'</div><p>المدة '+plan.days+' يومًا</p><ul><li>'+escape(plan.features)+'</li></ul>'+button("اختيار الباقة",role==="public"?"public":"member",role==="public"?"login":"checkout",role==="public"?"":plan.id)+'</div>',"plan-card")).join("")+'</div>';
}

function clubDetail(role,id) {
  const club = publishedClubs().find(item=>item.id===id);
  if(!club) return heading("النادي غير متاح")+panel(empty("راجع النوادي المتاحة","يعرض دليل Gym Manager النوادي المعتمدة.",button("عرض النوادي",role,"clubs")));
  return heading(escape(club.name),escape(club.district)+" · الرياض",button("العودة إلى النوادي",role,"clubs","","ghost"))+
    '<section class="hero"><div class="hero-copy"><h2>'+club.activity+'</h2><p>'+club.intro+'</p><div>'+button("احجز زيارة",role==="member"?"member":"public",role==="member"?"book":"login",role==="member"?club.id:"")+'</div></div></section>'+
    '<div class="grid section-block">'+panel('<h2>المرافق</h2><p>أجهزة اللياقة، غرف تبديل، ومدرّبون معتمدون.</p>')+panel('<h2>ساعات العمل</h2><p>الأحد إلى الخميس · 6 صباحًا إلى 10 مساءً</p>')+'</div><div class="section-block stack"><h2>الباقات المتاحة</h2>'+planCards(club.id,role)+'</div>';
}

function publicPage(page,param) {
  switch(page) {
    case "home": return '<section class="hero"><div class="hero-copy"><h1>رحلتك الرياضية<br><strong>تبدأ من هنا</strong></h1><p>اكتشف النوادي القريبة، احجز زيارة أو اختر الباقة المناسبة وتابع اشتراكك من مكان واحد.</p><div>'+button("استكشف النوادي","public","clubs")+'</div></div></section><section class="section-block stack"><div class="panel-title"><h2>نوادٍ رياضية مميزة</h2>'+button("عرض جميع النوادي","public","clubs","","ghost small")+'</div>'+clubCards(publishedClubs().slice(0,3),"public")+'<div class="features"><b>تصفّح النوادي</b><b>احجز زيارتك</b><b>تابع اشتراكك</b></div></section>';
    case "about": return heading("من نحن","Gym Manager منصة عربية لإدارة النوادي الرياضية.")+panel('<h2>خدمات المنصة</h2><p>تجمع المنصة اكتشاف النوادي وحجز الزيارات والباقات والدفع والحضور. يحصل كل دور على مساحة مخصصة للعمل داخل النادي أو عبر المنصة.</p>');
    case "clubs": return pageClubs("public");
    case "club-detail": return clubDetail("public",param);
    case "login":
    case "register": {
      const register = page==="register";
      const fields = (register?field("الاسم الكامل","name"):"")+field("البريد الإلكتروني","email","","email")+field("كلمة مرور تجريبية","password","","password",'required minlength="8"')+(register?select("نوع الحساب","role",[["member","عضو"],["owner","صاحب نادٍ"]],"member"):"");
      return heading(register?"أنشئ حسابك":"مرحبًا بعودتك","المعاينة تستخدم بيانات تجريبية. لا تدخل بياناتك الفعلية.")+'<div class="grid grid-wide">'+panel(form(page,fields+submit(register?"إنشاء حساب":"تسجيل الدخول"))+
        '<div class="section-block actions">'+button(register?"تسجيل الدخول":"إنشاء حساب","public",register?"login":"register","","ghost small")+(!register?button("استعادة كلمة المرور","public","recovery","","ghost small"):"")+'</div>')+
        '<div class="stack"><div class="hero auth-hero"><div class="hero-copy"><h2>تمارينك، على طريقتك</h2><p>اعثر على نادٍ مناسب ونظّم حجوزاتك واشتراكك في Gym Manager.</p></div></div>'+
        panel('<h2>معاينة الأدوار</h2><div class="actions section-block">'+Object.keys(titles).filter(k=>k!=="public").map(k=>button(roles[k],k,"dashboard","","ghost small")).join("")+'</div>')+'</div></div>';
    }
    case "recovery": return heading("استعادة كلمة المرور","معاينة لخطوة طلب رابط إعادة التعيين.")+panel(form("recovery",field("البريد الإلكتروني","email","","email")+submit("طلب رابط الاستعادة")));
    default:return publicPage("home");
  }
}

function bookingsTable(owner=false) {
  const records = owner ? state.bookings.filter(item=>item.club==="peak") : state.bookings;
  return dataTable(owner?"طلبات الحجز":"سجل الحجوزات",[owner?"العضو":"النادي","النشاط","الموعد","الحالة","الإجراء"],records.map(item=>{
    let controls = "—";
    if(owner && item.status==="قيد المراجعة") controls = '<div class="actions">'+action("قبول","approve-book",item.id,"small positive")+button("رفض","owner","reject-book",item.id,"small danger")+'</div>';
    if(owner && item.status==="مؤكد") controls = action("إتمام زيارة","complete-book",item.id,"small ghost");
    if(!owner && ["قيد المراجعة","مؤكد"].includes(item.status)) controls = action("إلغاء","cancel-book",item.id,"small danger");
    return [escape(owner?item.name:venue(item.club).name),item.activity,item.slot,badge(item.status)+(item.reason?'<br><small>'+escape(item.reason)+'</small>':""),controls];
  }),"يظهر الحجز هنا بعد اختيار موعد وإرسال الطلب.");
}

function paymentTable(owner=false) {
  return dataTable("سجل المدفوعات",["المرجع","الباقة","القيمة","الحالة","التاريخ"],state.payments.filter(item=>!owner||item.club==="peak").map(item=>[item.id,escape(item.name),money(item.amount),badge(item.status),date(item.time)]),"تظهر هنا محاولات الدفع والإيصالات عند شراء باقة.");
}

function subscriptionTable(owner=false) {
  return dataTable("سجل الاشتراكات",[owner?"العضو":"النادي","الباقة","الحالة","البدء","الانتهاء"],state.subscriptions.filter(item=>!owner||item.club==="peak").map(item=>[escape(owner?state.profile.name:venue(item.club).name),escape(item.name),badge(item.status),item.start?date(item.start):"—",item.end?date(item.end):"—"]));
}

function attendanceTable(owner=false) {
  return dataTable("سجل الحضور",[owner?"العضو":"النادي","التوقيت","النتيجة","التفاصيل"],state.attendance.map(item=>[escape(owner?item.name:venue(item.club).name),date(item.time)+" · "+new Date(item.time).toLocaleTimeString("ar",{hour:"2-digit",minute:"2-digit"}),badge(item.status),escape(item.reason)]));
}

function checkout(id) {
  const order = state.checkout?.plan.id===id ? state.checkout : null;
  const plan = state.plans.find(entry=>entry.id===id && entry.status==="منشورة" && publishedClubs().some(club=>club.id===entry.club));
  if (!plan && !order) return heading("الباقة غير متاحة")+panel(empty("اختر باقة منشورة","يمكنك تصفح الباقات الحالية.",button("عرض الباقات","member","plans")));
  const summary = order?.plan || plan;
  const status = order ? badge(order.status) : badge("بانتظار الدفع");
  let buttons = action("ابدأ الدفع التجريبي","begin-payment",id,"primary");
  let message = "راجع تفاصيل الباقة، ثم افتح محاكاة الدفع.";
  if(order?.status==="قيد التأكيد") {
    message = "الطلب قيد التأكيد. الاشتراك يُفعّل بعد تأكيد الدفع.";
    buttons = action("محاكاة نجاح الدفع","pay-success",id,"primary")+action("محاكاة فشل الدفع","pay-fail",id,"danger");
  }
  if(order?.status==="فاشل") {
    message = "تعذر إتمام الدفع. بقي الاشتراك بانتظار الدفع ويمكن إعادة المحاولة.";
    buttons = action("إعادة المحاولة","begin-payment",id,"primary");
  }
  if(order?.status==="ناجح") {
    message = "تم تأكيد الدفع. راجع حالة اشتراكك أو إيصال العملية.";
    buttons = button("عرض الاشتراك","member","subscription")+button("عرض المدفوعات","member","payments","","ghost")+ action("محاكاة إعادة إشعار التأكيد","replay-payment",id,"small ghost")+(plan?action("تجديد الباقة","begin-payment",id,"small ghost"):"");
  }
  return heading("إتمام الاشتراك","تجربة محلية لحالات الدفع والاشتراك.")+'<div class="grid grid-wide">'+panel('<div class="stack"><div class="panel-title"><h2>حالة الدفع</h2>'+status+'</div>'+feedback(message,order?.status==="فاشل"?"bad":order?.status==="ناجح"?"ok":"warn")+'<div class="actions">'+buttons+'</div></div>')+panel('<h2>ملخص الباقة</h2>'+definition([["الباقة",escape(summary.name)],["النادي",escape(venue(summary.club).name)],["المدة",summary.days+" يومًا"],["الإجمالي",money(summary.price)]]))+'</div>';
}

function memberPage(page,param) {
  switch(page) {
    case "dashboard": {
      const next=state.bookings.find(item=>item.status==="مؤكد");
      const subscription=state.subscriptions.find(item=>item.status==="نشط");
      return heading("مرحبًا، "+escape(state.profile.name.split(" ")[0]),"تابع حجوزاتك واشتراكك ونشاطك في النادي.")+'<div class="stack"><section class="banner"><div><small>حجزك القادم</small><h2>'+(next?escape(venue(next.club).name):"ما عندك حجوزات مؤكدة")+'</h2><p>'+(next?next.slot:"تصفّح النوادي المتاحة واحجز زيارتك.")+'</p></div>'+button(next?"عرض حجوزاتي":"تصفّح النوادي","member",next?"bookings":"clubs")+'</section>'+
        stats([["حالة اشتراكك",subscription?"نشط":"غير نشط"],["الحجوزات",state.bookings.length],["تنبيهات جديدة",state.alerts.filter(a=>!a.read).length]])+
        '<section class="stack"><div class="panel-title"><h2>نوادٍ مقترحة لك</h2>'+button("تصفّح النوادي","member","clubs","","ghost small")+'</div>'+clubCards(publishedClubs().slice(0,3),"member")+'</section></div>';
    }
    case "clubs": return pageClubs("member");
    case "club-detail": return clubDetail("member",param);
    case "nearby": return heading("النوادي القريبة","استكشف الأندية في المدينة أو اعرض حالة تحديد الموقع.")+'<div class="grid grid-wide">'+panel('<div class="map" aria-label="خريطة توضيحية للرياض" role="region">'+venues.map((v,i)=>'<a class="pin button small" style="top:'+([28,55,69][i])+'%;right:'+([42,63,27][i])+'%" aria-label="'+v.name+'" href="'+link("member","club-detail",v.id)+'">'+(i+1)+'</a>').join("")+'<span>خريطة توضيحية · الرياض</span></div>')+panel('<div class="stack"><h2>بالقرب منك</h2><div class="actions">'+action("معاينة تعذّر تحديد الموقع","location-denied","","ghost small")+'</div>'+venues.map(v=>'<div class="panel-title"><div><h3>'+v.name+'</h3><p>'+v.district+' · '+v.distance+' كم</p></div>'+button("التفاصيل","member","club-detail",v.id,"ghost small")+'</div>').join("")+'</div>')+'</div>';
    case "book": {
      const club=publishedClubs().find(item=>item.id===param);
      if(!club) return heading("الحجز غير متاح")+panel(empty("النادي غير منشور","اختر نادٍ من الدليل.",button("عرض النوادي","member","clubs")));
      return heading("حجز زيارة",escape(club.name))+panel(form("new-book",'<input type="hidden" name="club" value="'+club.id+'">'+select("الموعد المتاح","slot",slotOptions.map(o=>[o.id,o.activity+" · "+o.label]))+submit("إرسال طلب الحجز")));
    }
    case "bookings": return heading("حجوزاتي","تابع مواعيدك وحالة كل حجز.",button("احجز زيارة","member","clubs","","ghost"))+bookingsTable();
    case "plans": {
      const clubs=publishedClubs();
      const club=clubs.find(item=>item.id===(param || state.selectedClub)) || clubs[0];
      if(!club) return heading("الباقات الرياضية")+panel(empty("لا توجد نوادٍ منشورة","راجع الدليل لاحقًا."));
      return heading("الباقات الرياضية","اختر النادي وراجع السعر والمدة قبل الشراء.")+'<div class="stack">'+panel(form("pick-club",select("النادي","club",clubs.map(item=>[item.id,item.name]),club.id)+submit("عرض الباقات")))+planCards(club.id,"member")+'</div>';
    }
    case "checkout": return checkout(param);
    case "subscription": {
      const active=state.subscriptions.find(item=>item.status==="نشط");
      return heading("اشتراكي","تابع العضوية الحالية والتجديد.",button("تصفح الباقات","member","plans","","ghost"))+'<div class="stack">'+(active?'<div class="banner"><div><small>'+escape(venue(active.club).name)+'</small><h2>'+escape(active.name)+'</h2><p>ينتهي في '+date(active.end)+'</p></div>'+button("جدد الاشتراك","member","plans",active.club)+'</div>':panel(empty("لا يوجد اشتراك نشط","يمكنك اختيار باقة من قائمة النوادي.")))+subscriptionTable()+'</div>';
    }
    case "payments": return heading("مدفوعاتي","عرض المدفوعات وحالة كل عملية.")+paymentTable();
    case "attendance": {
      const token=state.issued;
      return heading("الحضور بالرمز","اعرض الرمز أمام صاحب النادي ليستطيع تسجيل دخولك.")+'<div class="stack"><div class="grid grid-wide">'+panel('<div class="stack qr-panel"><h2>رمز الحضور</h2>'+(token?'<img src="assets/attendance-demo.png" width="232" height="232" alt="رمز QR تجريبي للحضور"><p dir="ltr">GM-ATTENDANCE-001</p>'+feedback(token.used?"هذا الرمز استُخدم. أنشئ رمزًا جديدًا.":"مدة صلاحية الرمز 60 ثانية.",token.used?"warn":"ok"):feedback("أنشئ رمزًا من اشتراكك النشط لعرضه هنا."))+'<div>'+action(token?"إنشاء رمز جديد":"إنشاء رمز الحضور","issue-qr","","primary")+'</div></div>')+
        panel('<div class="stack"><h2>طريقة الاستخدام</h2><p>1. افتح الرمز عند وصولك إلى النادي.<br>2. اعرضه على صاحب النادي خلال فترة الصلاحية.<br>3. راجع النتيجة في سجل حضورك.</p><p class="field-help">الرمز المعروض مخصص للمعاينة المحلية.</p></div>')+'</div>'+attendanceTable()+'</div>';
    }
    case "alerts": return heading("التنبيهات","تابع تذكيرات انتهاء الاشتراك.")+
      (state.alerts.length?'<div class="stack">'+state.alerts.map(item=>panel('<div class="panel-title"><h2>'+item.title+'</h2>'+badge(item.read?"مقروء":"غير مقروء")+'</div><p>'+item.body+'</p><div class="actions section-block">'+button("عرض الاشتراك","member","subscription","","ghost small")+(!item.read?action("تعليم كمقروء","read-alert",item.id,"small ghost"):"")+'</div>')).join("")+'</div>':panel(empty("لا تنبيهات","تظهر تذكيرات الاشتراك هنا.")));
    case "calories": return caloriesPage();
    case "assistant": return assistantPage();
    case "profile": {
      const f=state.profile;
      return heading("الملف الشخصي","عدّل معلومات حساب المعاينة.")+panel(form("profile",'<div class="form-grid">'+field("الاسم الكامل","name",f.name)+field("البريد الإلكتروني","email",f.email,"email")+field("رقم الجوال","phone",f.phone,"tel","")+field("المدينة","city",f.city)+'</div>'+submit("حفظ التغييرات")));
    }
    default: return memberPage("dashboard");
  }
}

function caloriesPage() {
  const f=state.calorie?.input || {};
  const result=state.calorie;
  return heading("حاسبة السعرات","قدّر احتياجك اليومي اعتمادًا على بياناتك ونشاطك.")+'<div class="grid grid-wide">'+panel(form("calories",'<div class="form-grid">'+
    field("العمر · سنة","age",f.age,"number",'required min="18" max="80"')+field("الوزن · كغ","weight",f.weight,"number",'required min="35" max="250" step=".1"')+field("الطول · سم","height",f.height,"number",'required min="130" max="220" step=".1"')+
    select("الجنس الحسابي","sex",[["female","أنثى"],["male","ذكر"]],f.sex)+select("مستوى النشاط","activity",[["1.2","قليل"],["1.375","خفيف"],["1.55","متوسط"],["1.725","مرتفع"]],f.activity)+
    select("الهدف","goal",[["maintain","المحافظة على الوزن"],["lose","خفض الوزن"],["gain","زيادة الوزن"]],f.goal)+'</div>'+submit("احسب الاحتياج")))+
    panel('<div class="stack"><h2>النتيجة التقريبية</h2>'+(result?'<div class="metric-result"><span>احتياج المحافظة اليومي</span><strong>'+new Intl.NumberFormat("ar-SA").format(result.kcal)+'</strong><span>سعرة حرارية يوميًا</span></div><p>هدفك المختار '+result.goal+'. الرقم المعروض تقدير للاحتياج عند المحافظة.</p>':empty("بانتظار البيانات","أدخل بياناتك لعرض تقدير يومي."))+'<p class="field-help">النتيجة إرشادية للبالغين.</p></div>')+'</div>';
}

function assistantPage() {
  return heading("المساعد الافتراضي","ابحث في الأسئلة المعتمدة عن النادي والخدمات.")+'<div class="grid grid-wide">'+panel('<div class="stack"><h2>اسأل عن الخدمة</h2>'+form("assistant",field("سؤالك","question",state.answer?.question || "", "text", 'required maxlength="180"')+submit("عرض الإجابة"))+(state.answer?feedback(state.answer.text):"")+'</div>')+
    panel('<h2>الأسئلة الشائعة</h2><div class="faq">'+questions.map(([q,a])=>'<details><summary>'+q+'</summary><p>'+a+'</p></details>').join("")+'</div>')+'</div>';
}

function ownerPage(page,param) {
  switch(page) {
    case "dashboard": return heading("لوحة صاحب النادي","نظرة على نشاط نادي القمة الرياضي.")+'<div class="stack">'+stats([["الأعضاء","١"],["حجوزات النادي",state.bookings.filter(b=>b.club==="peak").length],["مدفوعات ناجحة",money(state.payments.filter(p=>p.club==="peak"&&p.status==="ناجح").reduce((sum,p)=>sum+p.amount,0))]])+bookingsTable(true)+'</div>';
    case "club": {
      const f=state.clubProfile;
      return heading("إدارة النادي","حدّث المعلومات التي تظهر في دليل النوادي.")+panel(form("club-profile",field("اسم النادي","name",f.name)+field("العنوان","location",f.location)+field("ساعات العمل","hours",f.hours)+submit("حفظ التغييرات")));
    }
    case "members": return heading("إدارة الأعضاء","تابع أعضاء النادي وعضوياتهم.")+dataTable("أعضاء النادي",["الاسم","البريد الإلكتروني","نوع العضوية","الحالة","الإجراء"],[[escape(state.profile.name),escape(state.profile.email),"شهرية",badge(state.subscriptions[0].status),button("عرض الاشتراكات","owner","subscriptions","","small ghost")]]);
    case "bookings": return heading("إدارة الحجوزات","راجع طلبات الزيارة واقبلها أو ارفضها.")+bookingsTable(true);
    case "reject-book": return heading("رفض طلب الحجز","أدخل سبب الرفض ليظهر للعضو.")+panel(form("reject-book",'<input type="hidden" name="id" value="'+escape(param)+'">'+field("سبب الرفض","reason","","text",'required maxlength="120"')+submit("تأكيد الرفض")));
    case "plans": return heading("إدارة الباقات","حدّث الأسعار والمدد والمزايا المعروضة للأعضاء.",action("أضف باقة","edit-plan","new","primary"))+'<div class="stack">'+
      (state.editingPlan ? planForm() : "")+dataTable("باقات النادي",["الباقة","المدة","السعر","الحالة","الإجراء"],state.plans.filter(plan=>plan.club==="peak").map(plan=>[escape(plan.name),plan.days+" يومًا",money(plan.price),badge(plan.status),'<div class="actions">'+action("تعديل","edit-plan",plan.id,"small ghost")+action(plan.status==="منشورة"?"إيقاف":"نشر","toggle-plan",plan.id,"small ghost")+'</div>']))+'</div>';
    case "subscriptions": return heading("إدارة الاشتراكات","استعرض العضوية وحالتها وتواريخها.")+subscriptionTable(true);
    case "payments": return heading("المدفوعات","استعرض المدفوعات الخاصة بناديك.")+paymentTable(true);
    case "scan": return scanPage();
    case "attendance": return heading("سجل الحضور","راجع عمليات الدخول ونتيجة التحقق.",button("مسح رمز الحضور","owner","scan"))+attendanceTable(true);
    case "trainers": return trainersPage();
    default:return ownerPage("dashboard");
  }
}

function planForm() {
  const plan=state.plans.find(item=>item.id===state.editingPlan) || {};
  return panel('<div class="stack"><h2>'+(plan.id?"تعديل الباقة":"باقة جديدة")+'</h2>'+form("plan",'<div class="form-grid">'+field("اسم الباقة","name",plan.name)+field("السعر · ر.س.","price",plan.price,"number",'required min="1" step=".01"')+field("المدة · أيام","days",plan.days,"number",'required min="1" max="730"')+field("المزايا","features",plan.features)+'</div><div class="actions">'+submit("حفظ الباقة")+action("إلغاء","close-plan")+'</div>')+'</div>');
}

function scanPage() {
  return heading("مسح رمز الحضور","معاينة تحقق صاحب النادي من الرمز والاشتراك.")+'<div class="grid grid-wide">'+panel(form("scan",select("حالة الاختبار","scenario",[["current","الرمز الصادر من العضو"],["valid","رمز صالح"],["subscription","اشتراك منتهٍ"],["expired","رمز منتهٍ"],["duplicate","رمز مستخدم مسبقًا"],["club","رمز لنادٍ آخر"]])+submit("تحقق من الرمز")))+
    panel('<div class="stack"><h2>نتيجة المسح</h2>'+(state.scan?feedback(state.scan.message,state.scan.ok?"ok":"bad"):empty("بانتظار المسح","اختر حالة للتحقق من الرسالة وسجل الحضور."))+(state.scan?.ok?button("عرض سجل الحضور","owner","attendance","","ghost"):"")+'</div>')+'</div>';
}

function trainersPage() {
  return heading("المدرّبون والتكليفات","أضف مدربًا أو حدّث إسناد عضوه وجدوله.")+'<div class="stack">'+
    dataTable("مدرّبو النادي",["المدرّب","العضو المسند","الموعد","الحالة"],state.trainers.map(t=>[escape(t.name),escape(t.member),escape(t.session),badge(t.status)]))+
    panel('<div class="stack"><h2>إسناد مدرّب إلى عضو</h2>'+form("trainer",'<div class="form-grid">'+field("اسم المدرّب","name")+select("العضو المسند","member",[[state.profile.name,state.profile.name]])+field("موعد التدريب","session")+'</div>'+submit("حفظ التكليف"))+'</div>')+'</div>';
}

function trainerPage(page) {
  const assigned=state.trainers.filter(t=>t.name==="سليم ناصر");
  const schedule=dataTable("جدول التدريب",["الموعد","العضو","الحالة"],assigned.map(t=>[escape(t.session),escape(t.member),badge(t.status)]),"تظهر المواعيد بعد إسناد صاحب النادي.");
  if(page==="schedule") return heading("جدول التدريب","اطّلع على مواعيد التدريب المسندة إليك.")+schedule;
  if(page==="assigned") return heading("الأعضاء المسندون","تظهر المعلومات الرياضية للأعضاء المسندين إلى حسابك.")+dataTable("الأعضاء",["العضو","النادي","التكليف"],assigned.map(t=>[escape(t.member),"نادي القمة الرياضي","جلسة تدريب لياقة"]),"لا يوجد أعضاء مسندون حاليًا.");
  return heading("لوحة المدرّب","تابع جدولك والأعضاء المسندين إليك.")+'<div class="stack">'+stats([["النادي","القمة"],["الأعضاء المسندون",assigned.length],["مواعيد التدريب",assigned.length]])+schedule+'</div>';
}

function adminPage(page,param) {
  if(page==="clubs") return heading("إدارة النوادي","راجع النوادي وطلبات الاعتماد.")+dataTable("سجل النوادي",["النادي","صاحب النادي","الموقع","الحالة","الإجراء"],state.clubRequests.map(item=>[escape(item.name),item.owner,escape(item.location),badge(item.status)+(item.reason?'<br><small>'+escape(item.reason)+'</small>':""),'<div class="actions">'+(item.status==="قيد المراجعة"?action("اعتماد","approve-club",item.id,"positive small")+button("رفض","admin","reject-club",item.id,"danger small"):item.status==="معتمد"?action("تعليق","suspend-club",item.id,"danger small"):"—")+'</div>']));
  if(page==="reject-club") return heading("رفض اعتماد النادي","أدخل سبب القرار.")+panel(form("reject-club",'<input type="hidden" name="id" value="'+escape(param)+'">'+field("سبب الرفض","reason")+submit("حفظ القرار")));
  if(page==="users") return heading("إدارة المستخدمين","عرض الأدوار وحالات الحسابات.")+dataTable("حسابات المنصة",["المستخدم","الدور","الحالة","الإجراء"],state.users.map(item=>[item.name,item.role,badge(item.status),action(item.status==="نشط"?"تعليق":"تفعيل","toggle-user",item.id,"small ghost")]));
  return heading("لوحة المشرف","نظرة عامة على النوادي والمستخدمين والحجوزات.")+'<div class="stack">'+stats([["حسابات المنصة",state.users.length],["النوادي",state.clubRequests.length],["الحجوزات",state.bookings.length]])+
    dataTable("طلبات اعتماد الأندية",["النادي","الموقع","الحالة"],state.clubRequests.map(item=>[item.name,item.location,badge(item.status)]))+'<div>'+button("عرض إدارة النوادي","admin","clubs")+'</div></div>';
}

function navigation(role,page) {
  const section={"checkout":"plans","club-detail":"clubs","book":"bookings","reject-book":"bookings","reject-club":"clubs"}[page] || page;
  return nav[role].map(([id,label,icon])=>'<a href="'+link(role,id)+'"'+(id===section?' aria-current="page"':'')+'>'+(icon?'<span class="glyph" aria-hidden="true">'+icon+'</span>':"")+label+'</a>').join("");
}

function render(moveFocus=false) {
  let [role,page,param] = location.hash.slice(1).split("/");
  if(!Object.hasOwn(roles,role)) role="public";
  page ||= role==="public"?"home":"dashboard";
  const pages = {public:publicPage,member:memberPage,trainer:trainerPage,owner:ownerPage,admin:adminPage};
  current=[role,page,param];
  const interior = pages[role](page,param);
  rolePicker.value=role;
  if(role==="public") {
    workspace.innerHTML='<div class="public"><header class="public-top"><div class="public-inner"><a class="brand" href="#public/home">'+mark+'</a><nav class="public-nav" aria-label="الموقع العام">'+navigation(role,page)+'</nav><div class="actions">'+button("تسجيل الدخول","public","login","","ghost small")+button("إنشاء حساب","public","register","","dark small")+'</div></div></header><main class="content" id="content" tabindex="-1">'+interior+'</main><footer>Gym Manager · منصة إدارة النوادي الرياضية</footer></div>';
  } else {
    const name=role==="member"?state.profile.name:people[role];
    workspace.innerHTML='<div class="shell"><aside class="sidebar" id="sidebar"><a class="brand" href="'+link(role,"dashboard")+'">'+mark+'</a><b class="side-title">'+titles[role]+'</b><nav class="side-nav" aria-label="'+titles[role]+'">'+navigation(role,page)+'</nav><a href="#public/home" class="exit">↪ الموقع العام</a></aside><div><header class="top"><button class="button ghost small mobile-toggle" type="button" aria-controls="sidebar" aria-expanded="false" data-action="toggle-nav">☰ القائمة</button><div class="top-meta">'+titles[role]+' / Gym Manager</div><div class="person"><span class="avatar" aria-hidden="true">'+escape(name[0])+'</span><b>'+escape(name)+'</b></div></header><main class="content" id="content" tabindex="-1">'+interior+'</main></div></div>';
  }
  if(moveFocus) {
    window.scrollTo(0,0);
    document.querySelector("#content").focus({preventScroll:true});
  }
}

function go(role,page,param="") {
  const target=link(role,page,param);
  if(location.hash===target) render(); else location.hash=target;
}

function beginPayment(id) {
  const plan=state.plans.find(item=>item.id===id && item.status==="منشورة" && publishedClubs().some(club=>club.id===item.club));
  if(!plan) return notify("الباقة غير متاحة.");
  let pending=state.subscriptions.find(item=>item.planId===id && item.status==="بانتظار الدفع");
  if(!pending) {
    pending={id:"S-"+(state.subscriptions.length+1),planId:id,club:plan.club,name:plan.name,price:plan.price,days:plan.days,status:"بانتظار الدفع"};
    state.subscriptions.push(pending);
  }
  const payment={id:"PAY-"+String(state.payments.length+1).padStart(3,"0"),club:plan.club,name:pending.name,amount:pending.price,status:"قيد التأكيد",time:Date.now()};
  state.payments.unshift(payment);
  state.checkout={plan:{...plan,name:pending.name,price:pending.price,days:pending.days},subId:pending.id,paymentId:payment.id,status:payment.status};
}

function settlePayment(success) {
  const order=state.checkout;
  if(!order || order.status!=="قيد التأكيد") return notify("سبق التعامل مع هذه المحاولة.");
  const payment=state.payments.find(item=>item.id===order.paymentId);
  order.status=payment.status=success?"ناجح":"فاشل";
  if(!success) return;
  const record=state.subscriptions.find(item=>item.id===order.subId);
  const currentTime=Date.now();
  const latestEnd=Math.max(currentTime,...state.subscriptions.filter(item=>item.club===record.club && ["نشط","مجدول"].includes(item.status)).map(item=>item.end));
  record.start=latestEnd;
  record.end=latestEnd+record.days*day;
  record.status=latestEnd>currentTime?"مجدول":"نشط";
}

function scan(scenario) {
  const errors={subscription:"الاشتراك منتهٍ. يمكن للعضو تجديد العضوية.",expired:"انتهت صلاحية الرمز. اطلب رمزًا جديدًا.",duplicate:"تم استخدام الرمز مسبقًا. لم يُضف سجل حضور آخر.",club:"الرمز صادر لنادٍ آخر."};
  if(errors[scenario]) return {ok:false,message:errors[scenario]};
  if(scenario==="valid") state.issued={time:Date.now(),used:false};
  const token=state.issued;
  if(!token) return {ok:false,message:"لم يصدر العضو رمزًا بعد. افتح شاشة العضو وأنشئ الرمز أولًا."};
  if(token.used) return {ok:false,message:errors.duplicate};
  if(Date.now()-token.time>=60_000) return {ok:false,message:errors.expired};
  token.used=true;
  state.attendance.unshift({id:"A-"+(state.attendance.length+1),club:"peak",name:state.profile.name,time:Date.now(),status:"مقبول",reason:"تم قبول رمز العضو"});
  return {ok:true,message:"تم قبول الحضور وحفظ سجل دخول العضو."};
}

function bookingAction(name,id) {
  const item=state.bookings.find(record=>record.id===id);
  if(!item) return;
  const transitions={"approve-book":["قيد المراجعة","مؤكد"],"complete-book":["مؤكد","مكتمل"],"cancel-book":["","ملغى"]};
  const [prior,next]=transitions[name];
  if((prior && item.status!==prior)||(!prior&&!["قيد المراجعة","مؤكد"].includes(item.status))) return;
  item.status=next;
  notify("حالة الحجز: "+next);
}

workspace.addEventListener("click",event=>{
  const control=event.target.closest("[data-action]");
  if(!control) return;
  const {action:name,value}=control.dataset;
  switch(name) {
    case "toggle-nav": {
      const open=document.querySelector("#sidebar").classList.toggle("open");
      control.setAttribute("aria-expanded",String(open)); return;
    }
    case "begin-payment": beginPayment(value); break;
    case "pay-success": settlePayment(true); break;
    case "pay-fail": settlePayment(false); break;
    case "replay-payment": settlePayment(true); return notify("تأكيد مكرر: بقي الإيصال والاشتراك كما هما.");
    case "issue-qr":
      if(!state.subscriptions.some(item=>item.club==="peak"&&item.status==="نشط")) return notify("تحتاج اشتراكًا نشطًا في النادي.");
      state.issued={time:Date.now(),used:false}; break;
    case "read-alert": state.alerts.find(item=>item.id===value).read=true; break;
    case "approve-book": case "complete-book": case "cancel-book": bookingAction(name,value); break;
    case "approve-club": state.clubRequests.find(item=>item.id===value).status="معتمد"; break;
    case "suspend-club": state.clubRequests.find(item=>item.id===value).status="معلّق"; break;
    case "toggle-user": {
      const item=state.users.find(record=>record.id===value);
      item.status=item.status==="نشط"?"معلّق":"نشط"; break;
    }
    case "edit-plan": state.editingPlan=value; break;
    case "close-plan": state.editingPlan=null; break;
    case "toggle-plan": {
      const plan=state.plans.find(item=>item.id===value);
      plan.status=plan.status==="منشورة"?"موقوفة":"منشورة"; break;
    }
    case "location-denied": return notify("تعذّر تحديد الموقع. يمكنك متابعة الاستعراض حسب أحياء الرياض.");
    default:return;
  }
  render();
});

workspace.addEventListener("submit",event=>{
  const target=event.target;
  if(!target.matches("[data-form]")) return;
  event.preventDefault();
  const data=Object.fromEntries(new FormData(target));
  switch(target.dataset.form) {
    case "login": return go("member","dashboard");
    case "register": return go(data.role,"dashboard");
    case "recovery": return notify("تمت معاينة طلب رابط الاستعادة. الإرسال متوقف في النموذج المحلي.");
    case "search": state.search=data.search.trim(); state.district=data.district; break;
    case "pick-club": state.selectedClub=data.club; return go("member","plans",data.club);
    case "new-book": {
      const slot=slotOptions.find(item=>item.id===data.slot);
      const occupied=state.bookings.some(item=>item.club===data.club&&item.slot===slot.label&&["قيد المراجعة","مؤكد"].includes(item.status));
      if(occupied) return notify("عندك طلب قائم في نفس الموعد. جرّب موعدًا آخر.");
      state.bookings.unshift({id:"B-"+Date.now(),club:data.club,name:state.profile.name,activity:slot.activity,slot:slot.label,status:"قيد المراجعة"});
      notify("أُرسل طلب الحجز."); return go("member","bookings");
    }
    case "reject-book": {
      const item=state.bookings.find(record=>record.id===data.id);
      if(item?.status==="قيد المراجعة") Object.assign(item,{status:"مرفوض",reason:data.reason});
      return go("owner","bookings");
    }
    case "reject-club": {
      const item=state.clubRequests.find(record=>record.id===data.id);
      if(item?.status==="قيد المراجعة") Object.assign(item,{status:"مرفوض",reason:data.reason});
      return go("admin","clubs");
    }
    case "profile": state.profile=data; notify("حُفظ الملف في المعاينة."); break;
    case "club-profile": {
      state.clubProfile=data;
      const record=state.clubRequests.find(item=>item.id==="peak");
      Object.assign(record,{name:data.name,location:data.location});
      notify("حُفظت بيانات النادي في المعاينة."); break;
    }
    case "trainer": state.trainers.push({...data,id:"T-"+Date.now(),status:"نشط"}); notify("حُفظ التكليف."); break;
    case "scan": state.scan=scan(data.scenario); break;
    case "plan": {
      const record=state.plans.find(item=>item.id===state.editingPlan);
      const values={...data,price:Number(data.price),days:Number(data.days)};
      if(record) Object.assign(record,values);
      else state.plans.push({...values,id:"P-"+Date.now(),club:"peak",status:"منشورة"});
      state.editingPlan=null; notify("حُفظت الباقة."); break;
    }
    case "calories": {
      const base=10*Number(data.weight)+6.25*Number(data.height)-5*Number(data.age)+(data.sex==="male"?5:-161);
      state.calorie={kcal:Math.round(base*Number(data.activity)),input:data,goal:{maintain:"المحافظة على الوزن",lose:"خفض الوزن",gain:"زيادة الوزن"}[data.goal]};
      break;
    }
    case "assistant": {
      const query=data.question.trim();
      const match=questions.find(([question])=>question===query) || questions.find(([question])=>query.length>2&&question.includes(query));
      state.answer={question:query,text:match?match[1]:"ما لقينا إجابة مطابقة. راجع الأسئلة الشائعة أو تواصل مع إدارة النادي."};
      break;
    }
    default:return;
  }
  render();
});

rolePicker.addEventListener("change",()=>go(rolePicker.value,rolePicker.value==="public"?"home":"dashboard"));
document.querySelector("#reset-demo").addEventListener("click",()=>{state=initialState();render();notify("رجعت بيانات المعاينة للحالة الأولى.");});
window.addEventListener("hashchange",()=>{if(location.hash!=="#content") render(true);});
render();
