"""Builds the UI screens in design/project/. Run: python3 build.py"""
import json, pathlib
OUT = pathlib.Path(__file__).parent / "project"

CSS = """
body{margin:0}
*{box-sizing:border-box}
a{color:#0B7C79;text-decoration:none}a:hover{color:#075E5B}
.app{display:flex;flex-wrap:wrap;align-items:stretch;background:#F4F6F9;color:#102A43;font-family:'Hind Siliguri',sans-serif;font-size:14px;line-height:1.5}
.side{flex:1 0 232px;max-width:100%;background:#102A43;padding:16px 12px;display:flex;flex-direction:column;gap:2px}
.side a,.side .sub a{display:flex;align-items:center;min-height:40px;padding:0 12px;border-radius:8px;color:#D9E2EC}
.side a:hover{background:#1D3B58;color:#fff}
.side a.on{background:#0B7C79;color:#fff;font-weight:600}
.sub{display:flex;flex-direction:column;gap:2px;margin:2px 0 4px 16px;padding-left:8px;border-left:1px solid #334E68}
.side .sub a{min-height:34px;font-size:13px}
.side .sub a.here{background:#1D3B58;color:#fff;font-weight:600}
.main{flex:999 1 640px;min-width:0;display:flex;flex-direction:column}
.top{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;background:#fff;border-bottom:1px solid #E3E8EF;padding:12px 24px;min-height:68px}
.top h1{margin:0;font-size:20px;line-height:1.3}
.body{padding:24px;display:flex;flex-direction:column;gap:16px}
.row{display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start}
.tools{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.card{background:#fff;border:1px solid #E3E8EF;border-radius:12px;padding:16px;min-width:0}
.card h2{margin:0 0 12px;font-size:16px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px}
.k{color:#52667A}.v{display:block;font-size:26px;font-weight:700;line-height:1.35}
.red{color:#B42318}.green{color:#067647}.amber{color:#93540A}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 16px;border-radius:8px;border:1px solid #BCCCDC;background:#fff;color:#102A43;font:inherit;font-weight:600;cursor:pointer}
a.btn{color:#102A43}
.btn.pri,a.btn.pri{background:#0B7C79;border-color:#0B7C79;color:#fff}
.field{display:flex;flex-direction:column;gap:4px;flex:1 1 220px;min-width:0;font-weight:500}
input,select,textarea{min-height:44px;width:100%;border:1px solid #BCCCDC;border-radius:8px;padding:8px 12px;font:inherit;background:#fff;color:#102A43}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:560px}
th{background:#F0F4F8;color:#52667A;font-weight:600;text-align:left;padding:10px 12px;white-space:nowrap}
td{padding:11px 12px;border-top:1px solid #E3E8EF}
th.n,td.n{text-align:right;white-space:nowrap}
tr.sum td{font-weight:700;background:#F8FAFC}
.tag{display:inline-block;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:600;background:#F0F4F8;color:#334E68;white-space:nowrap}
.tag.r{background:#FEE4E2;color:#B42318}.tag.g{background:#DCFAE6;color:#067647}.tag.a{background:#FEF0C7;color:#93540A}
.line{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:10px 0;border-top:1px solid #E3E8EF}
"""

MENU = [
 ("home","ড্যাশবোর্ড","Main.dc.html",[]),
 ("sale","বিক্রি","POS.dc.html",["POS","বিক্রির তালিকা","হোল্ড করা বিল","বিক্রি ফেরত"]),
 ("buy","কেনা",None,["নতুন কেনা","কেনার তালিকা","কেনা ফেরত"]),
 ("stock","স্টক",None,["বর্তমান স্টক","স্থানান্তর","বস্তা ভাঙা ও প্যাকিং","সমন্বয়","গুদাম"]),
 ("product","পণ্য",None,[]),
 ("party","কাস্টমার ও সাপ্লায়ার",None,[]),
 ("due","বকেয়া ও দেনা","Dues.dc.html",["কাস্টমারের বকেয়া","সাপ্লায়ারের দেনা","আদায়","পেমেন্ট"]),
 ("acc","হিসাব",None,["ক্যাশ-বিকাশ-ব্যাংক","খরচ","দিন বন্ধ"]),
 ("rep","রিপোর্ট","Reports.dc.html",["বিক্রি","কেনা","স্টক","বকেয়া","দেনা","লাভ-ক্ষতি","ক্যাশ বই","খরচ","স্টাফ","SMS"]),
 ("sms","SMS","SMS.dc.html",["SMS পাঠান","পাঠানোর ইতিহাস","টেমপ্লেট"]),
 ("staff","স্টাফ","Staff.dc.html",["স্টাফ তালিকা","অনুমতি","কার্যকলাপ"]),
 ("set","সেটিংস","SMS.dc.html",["দোকান","মেমো ও প্রিন্ট","SMS API ও নিয়ম","ব্যাকআপ"]),
 ("me","আমার প্রোফাইল","Profile.dc.html",[]),
]

def side(active, here):
    h = ['<nav class="side" aria-label="প্রধান মেনু"><div style="color:#fff;font-size:22px;font-weight:700;padding:0 12px 16px">সার খাতা</div>']
    for key,label,href,subs in MENU:
        on = ' class="on"' if key==active else ''
        h.append(f'<a{on} href="{href or "#"}">{label}</a>')
        if key==active and subs:
            h.append('<div class="sub">'+"".join(f'<a class="{"here" if s==here else ""}" href="{href or "#"}">{s}</a>' for s in subs)+'</div>')
    h.append('</nav>')
    return "".join(h)

def page(file, title, body, script="class Component extends DCLogic {}", w=1280, h=900):
    OUT.joinpath(file).write_text(f"""<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<title>{title}</title>
<script src="./support.js"></script>
</head>
<body>
<x-dc>
<helmet>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap">
<style>{CSS}</style>
</helmet>
{body}
</x-dc>
<script type="text/x-dc" data-dc-script data-props='{{"$preview":{{"width":{w},"height":{h}}}}}'>
{script}
</script>
</body>
</html>
""", encoding="utf-8")

def shell(file, title, active, here, actions, content, **kw):
    page(file, "সার খাতা: "+title, f'<div class="app" style="min-height:{kw.get("h",900)}px">{side(active,here)}<main class="main"><header class="top"><h1>{title}</h1><div class="tools">{actions}</div></header><div class="body">{content}</div></main></div>', **kw)

def table(heads, rows, numeric=(), total=None):
    c = lambda i: ' class="n"' if i in numeric else ''
    t = '<div class="scroll"><table><thead><tr>'+"".join(f'<th{c(i)}>{x}</th>' for i,x in enumerate(heads))+'</tr></thead><tbody>'
    for r in rows: t += '<tr>'+"".join(f'<td{c(i)}>{x}</td>' for i,x in enumerate(r))+'</tr>'
    if total: t += '<tr class="sum">'+"".join(f'<td{c(i)}>{x}</td>' for i,x in enumerate(total))+'</tr>'
    return t+'</tbody></table></div>'

def stat(k,v,note,cls=""):
    return f'<div class="card"><span class="k">{k}</span><span class="v {cls}">{v}</span><span class="k">{note}</span></div>'

PERIOD = '<select aria-label="সময়" style="width:auto"><option>আজ</option><option>গত 7 দিন</option><option>এই মাস</option><option>নিজের তারিখ</option></select><select aria-label="গুদাম" style="width:auto"><option>সব গুদাম</option><option>বাজার গুদাম</option><option>বাড়ির গুদাম</option></select>'
EXPORT = '<button type="button" class="btn">প্রিন্ট</button><button type="button" class="btn">PDF</button><button type="button" class="btn">Excel</button>'

# 1. dashboard
months = [("জুলাই",7),("আগস্ট",9),("সেপ্টে",6),("অক্টো",8),("নভে",12),("ডিসে",14)]
bars = "".join(f'<div style="flex:1">{v}<div style="height:{v*11}px;background:{"#0B7C79" if m=="ডিসে" else "#9FD6D4"};border-radius:6px 6px 0 0"></div>{m}</div>' for m,v in months)
quick = "".join(f'<a class="btn{p}" href="{h}">{t}</a>' for t,h,p in [("+ নতুন বিক্রি","POS.dc.html"," pri"),("আদায় নিন","Dues.dc.html",""),("নতুন কেনা","#",""),("খরচ লিখুন","#","")])
dash = f'<div class="tools">{quick}</div>'
dash += '<div class="stats" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">'+stat("আজকের বিক্রি","৳48,650","14টি মেমো")+stat("আজকের আদায়","৳12,300","5 জন","green")+stat("কাস্টমারের বকেয়া","৳1,86,400","62 জন","red")+stat("সাপ্লায়ারের দেনা","৳3,42,000","3 জন","amber")+stat("হাতে নগদ","৳27,850","বিকাশ ৳9,400")+stat("আজকের লাভ","৳3,120","শুধু মালিক দেখেন","green")+'</div>'
dash += '<div class="row"><section class="card" style="flex:2 1 460px"><h2>গুদামভিত্তিক স্টক (50 কেজি বস্তা)</h2>'+table(["পণ্য","বাজার","বাড়ি","মোট"],[["ইউরিয়া",120,85,"<b>205</b>"],["টিএসপি",64,30,"<b>94</b>"],["ডিএপি",9,0,'<span class="tag r">9 · কম</span>'],["এমওপি",48,22,"<b>70</b>"]],(1,2,3))+'</section>'
dash += f'<section class="card" style="flex:1 1 300px"><h2>মাসিক বিক্রি (লাখ টাকা)</h2><div role="img" aria-label="জুলাই থেকে ডিসেম্বরের বিক্রি 7, 9, 6, 8, 12, 14 লাখ" style="display:flex;align-items:flex-end;gap:12px;height:200px;text-align:center;font-size:12px;color:#52667A">{bars}</div></section></div>'
dash += '<div class="row"><section class="card" style="flex:1 1 320px"><h2>পুরোনো বকেয়া</h2>'+"".join(f'<div class="line"><div>{n}<div class="k">{d} দিন</div></div><div class="tools"><b class="red">৳{a}</b><button type="button" class="btn">তাগাদা</button></div></div>' for n,d,a in [("রহিম মিয়া",45,"14,500"),("করিম শেখ",32,"8,200"),("সালমা বেগম",30,"3,750")])+'</section>'
dash += '<section class="card" style="flex:1 1 320px"><h2>সাম্প্রতিক লেনদেন</h2>'+"".join(f'<div class="line"><div>{a}<div class="k">{b}</div></div><b>{c}</b></div>' for a,b,c in [("বিক্রি · মেমো 1042","ইউরিয়া 4 বস্তা · নগদ","৳5,400"),("আদায় · রহিম মিয়া","বিকাশ","৳2,000"),("কেনা · সাপ্লায়ার 1","টিএসপি 40 বস্তা · বাকি","৳52,000")])+'</section></div>'
shell("Main.dc.html","ড্যাশবোর্ড","home","",PERIOD,dash,h=1100)

# 2/3. POS
LOGIC = """
const P=[['u50','ইউরিয়া','50 কেজি বস্তা',1350,120,'bag'],['t50','টিএসপি','50 কেজি বস্তা',1400,64,'bag'],['d50','ডিএপি','50 কেজি বস্তা',1100,9,'bag'],['m50','এমওপি','50 কেজি বস্তা',1050,48,'bag'],['u5','ইউরিয়া','5 কেজি প্যাকেট',145,60,'pack'],['t5','টিএসপি','5 কেজি প্যাকেট',150,35,'pack'],['u1','ইউরিয়া','1 কেজি প্যাকেট',30,80,'pack'],['ux','ইউরিয়া','খোলা (কেজি)',29,150,'loose'],['tx','টিএসপি','খোলা (কেজি)',30,90,'loose']];
const C=[['cash','নগদ ক্রেতা',0],['r','রহিম মিয়া',14500],['k','করিম শেখ',8200]];
const tk=(n)=>'৳'+Math.round(n).toLocaleString('en-IN');
class Component extends DCLogic {
  state={cart:{u50:4},filter:'all',q:'',cust:'cash',paid:'',disc:'',msg:'',open:false};
  renderVals(){
    const s=this.state, set=(o)=>this.setState(o);
    const qty=(id,v)=>{const p=P.find(x=>x[0]===id);const c={...s.cart};v=Math.max(0,Math.min(p[4],v));if(v)c[id]=v;else delete c[id];set({cart:c,msg:v===p[4]?'স্টকে আছে '+p[4]+'টি, এর বেশি বিক্রি হবে না':''});};
    const items=Object.keys(s.cart).map(id=>{const p=P.find(x=>x[0]===id),n=s.cart[id];return{name:p[1]+' · '+p[2],rate:n+' × '+tk(p[3]),total:tk(n*p[3]),n,inc:()=>qty(id,n+1),dec:()=>qty(id,n-1),del:()=>qty(id,0),type:(e)=>qty(id,Number(e.target.value)||0)};});
    const sub=Object.keys(s.cart).reduce((a,id)=>a+s.cart[id]*P.find(x=>x[0]===id)[3],0);
    const total=Math.max(0,sub-(Number(s.disc)||0));
    const paid=Number(s.paid)||0, due=Math.max(0,total-paid), back=Math.max(0,paid-total);
    const cu=C.find(x=>x[0]===s.cust);
    const products=P.filter(p=>(s.filter==='all'||p[5]===s.filter)&&(p[1]+p[2]).includes(s.q)).map(p=>({name:p[1],size:p[2],price:tk(p[3]),stock:'স্টক '+p[4],add:()=>qty(p[0],(s.cart[p[0]]||0)+1)}));
    const chips=[['all','সব'],['bag','বস্তা'],['pack','প্যাকেট'],['loose','খোলা']].map(([k,l])=>({label:l,cls:s.filter===k?'btn pri':'btn',pick:()=>set({filter:k})}));
    const save=()=>{if(!items.length)return set({msg:'আগে পণ্য যোগ করুন'});if(due>0&&s.cust==='cash')return set({msg:'নগদ ক্রেতার বাকি রাখা যায় না। কাস্টমার বাছুন বা পুরো টাকা নিন।'});set({cart:{},paid:'',disc:'',open:false,msg:'বিক্রি সেভ হয়েছে (নমুনা) · '+tk(total)});};
    return{products,chips,items,save,empty:!items.length,count:items.length,q:s.q,cust:s.cust,paid:s.paid,disc:s.disc,msg:s.msg,hasMsg:!!s.msg,open:s.open,closed:!s.open,
      sub:tk(sub),total:tk(total),due:tk(due),back:tk(back),hasDue:due>0,hasBack:back>0,oldDue:tk(cu[2]),newDue:tk(cu[2]+(s.cust==='cash'?0:due)),
      search:(e)=>set({q:e.target.value}),pickCust:(e)=>set({cust:e.target.value,msg:''}),setPaid:(e)=>set({paid:e.target.value}),setDisc:(e)=>set({disc:e.target.value}),
      full:()=>set({paid:String(total)}),p500:()=>set({paid:String(paid+500)}),p1000:()=>set({paid:String(paid+1000)}),none:()=>set({paid:''}),
      hold:()=>set({cart:{},paid:'',disc:'',open:false,msg:'বিল হোল্ড করা হয়েছে (নমুনা)'}),show:()=>set({open:true}),hide:()=>set({open:false})};
  }
}
"""
PRODUCTS = lambda cols: f'''<div style="display:grid;grid-template-columns:{cols};gap:12px"><sc-for list="{{{{ products }}}}" as="p" hint-placeholder-count="8"><button type="button" class="card" onClick="{{{{ p.add }}}}" style="text-align:left;font:inherit;color:inherit;cursor:pointer;padding:12px;display:flex;flex-direction:column;gap:2px;min-height:116px"><b style="font-size:17px">{{{{ p.name }}}}</b><span class="k">{{{{ p.size }}}}</span><span style="display:flex;justify-content:space-between;align-items:baseline;margin-top:auto"><b style="color:#0B7C79;font-size:17px">{{{{ p.price }}}}</b><span class="k" style="font-size:12px">{{{{ p.stock }}}}</span></span></button></sc-for></div>'''
SEARCH = '<input aria-label="পণ্য খুঁজুন" placeholder="পণ্য খুঁজুন (F2)" value="{{ q }}" onChange="{{ search }}">'
CHIPS = '<div class="tools"><sc-for list="{{ chips }}" as="c" hint-placeholder-count="4"><button type="button" class="{{ c.cls }}" onClick="{{ c.pick }}">{{ c.label }}</button></sc-for></div>'
MSG = '<sc-if value="{{ hasMsg }}" hint-placeholder-val="{{ false }}"><div role="status" style="background:#FEF0C7;color:#93540A;border-radius:8px;padding:8px 12px;font-weight:600">{{ msg }}</div></sc-if>'
CUST = '''<div style="display:flex;gap:8px"><select aria-label="কাস্টমার" value="{{ cust }}" onChange="{{ pickCust }}"><option value="cash">নগদ ক্রেতা</option><option value="r">রহিম মিয়া · 01XXXXXXXXX</option><option value="k">করিম শেখ · 01XXXXXXXXX</option></select><button type="button" class="btn" aria-label="নতুন কাস্টমার" style="min-height:44px">+</button></div><div class="k">আগের বকেয়া: {{ oldDue }}</div>'''
CART = '''<sc-if value="{{ empty }}" hint-placeholder-val="{{ false }}"><div class="k" style="text-align:center;padding:24px;border:1px dashed #BCCCDC;border-radius:8px">পণ্যে চাপ দিলে বিলে যোগ হবে</div></sc-if>
<sc-for list="{{ items }}" as="i" hint-placeholder-count="1"><div style="border-top:1px solid #E3E8EF;padding:10px 0;display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;gap:8px"><b>{{ i.name }}</b><b>{{ i.total }}</b></div><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><div style="display:flex;gap:4px;align-items:center"><button type="button" class="btn" aria-label="কমান" style="width:44px;min-height:44px;padding:0" onClick="{{ i.dec }}">−</button><input aria-label="পরিমাণ" inputmode="numeric" value="{{ i.n }}" onChange="{{ i.type }}" style="width:64px;text-align:center"><button type="button" class="btn" aria-label="বাড়ান" style="width:44px;min-height:44px;padding:0" onClick="{{ i.inc }}">+</button></div><span class="k">{{ i.rate }}</span><button type="button" class="btn" aria-label="বাদ দিন" style="width:44px;min-height:44px;padding:0;color:#B42318" onClick="{{ i.del }}">×</button></div></div></sc-for>'''
PAY = '''<div style="border-top:1px solid #E3E8EF;padding-top:12px;display:flex;flex-direction:column;gap:10px">
<div style="display:flex;justify-content:space-between"><span class="k">উপমোট</span><span>{{ sub }}</span></div>
<div style="display:flex;gap:8px"><label class="field" style="flex:1 1 0">ছাড় (৳)<input inputmode="numeric" value="{{ disc }}" onChange="{{ setDisc }}"></label><label class="field" style="flex:1 1 0">পরিবহন (৳)<input inputmode="numeric" placeholder="0"></label></div>
<div style="display:flex;justify-content:space-between;align-items:baseline"><b>সর্বমোট</b><b style="font-size:28px">{{ total }}</b></div>
<div style="display:flex;gap:8px"><label class="field" style="flex:1 1 0">প্রাপ্ত টাকা<input inputmode="numeric" placeholder="0" value="{{ paid }}" onChange="{{ setPaid }}"></label><label class="field" style="flex:1 1 0">মাধ্যম<select><option>ক্যাশ</option><option>বিকাশ</option><option>নগদ (মোবাইল)</option><option>ব্যাংক</option></select></label></div>
<div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px"><button type="button" class="btn" style="padding:0" onClick="{{ full }}">পুরো</button><button type="button" class="btn" style="padding:0" onClick="{{ p500 }}">+500</button><button type="button" class="btn" style="padding:0" onClick="{{ p1000 }}">+1000</button><button type="button" class="btn" style="padding:0" onClick="{{ none }}">বাকি</button></div>
<sc-if value="{{ hasDue }}" hint-placeholder-val="{{ true }}"><div style="display:flex;justify-content:space-between;font-weight:700" class="red"><span>বাকি থাকবে</span><span>{{ due }}</span></div></sc-if>
<sc-if value="{{ hasBack }}" hint-placeholder-val="{{ false }}"><div style="display:flex;justify-content:space-between;font-weight:700" class="green"><span>ফেরত দিন</span><span>{{ back }}</span></div></sc-if>
<div style="display:flex;justify-content:space-between"><span class="k">কাস্টমারের মোট বকেয়া হবে</span><span>{{ newDue }}</span></div>
<label style="display:flex;align-items:center;gap:8px;min-height:32px"><input type="checkbox" checked style="width:20px;min-height:20px">কাস্টমারকে SMS পাঠান</label>
<div style="display:flex;gap:8px"><button type="button" class="btn" style="min-height:52px" onClick="{{ hold }}">হোল্ড</button><button type="button" class="btn pri" style="flex:1;min-height:52px;font-size:18px" onClick="{{ save }}">বিক্রি সেভ করুন</button></div></div>'''

pos = f'<div class="row" style="align-items:flex-start"><div style="flex:999 1 420px;min-width:0;display:flex;flex-direction:column;gap:12px">{SEARCH}{CHIPS}{PRODUCTS("repeat(auto-fill,minmax(160px,1fr))")}</div><aside class="card" style="flex:1 1 360px;max-width:100%;display:flex;flex-direction:column;gap:10px"><h2 style="margin:0">বিল · মেমো 1043</h2>{CUST}{MSG}{CART}{PAY}</aside></div>'
shell("POS.dc.html","বিক্রি (POS)","sale","POS",'<select aria-label="গুদাম" style="width:auto"><option>বাজার গুদাম</option><option>বাড়ির গুদাম</option></select><a class="btn" href="Main.dc.html">হোল্ড বিল (2)</a>',pos,script=LOGIC,h=1100)

TABS = lambda on: '<nav aria-label="নিচের মেনু" style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));background:#fff;border-top:1px solid #E3E8EF">'+"".join(f'<a href="{h}" style="display:flex;align-items:center;justify-content:center;min-height:56px;font-size:13px;{"background:#0B7C79;color:#fff;font-weight:700" if t==on else "color:#52667A"}">{t}</a>' for t,h in [("হোম","Mobile.dc.html"),("স্টক","Mobile.dc.html"),("বিক্রি","MobilePOS.dc.html"),("বকেয়া","Dues.dc.html"),("আরও","Profile.dc.html")])+'</nav>'
PHONE = lambda head, body, on: f'<div style="width:390px;height:844px;display:flex;flex-direction:column;background:#F4F6F9;color:#102A43;font-family:\'Hind Siliguri\',sans-serif;font-size:14px;line-height:1.5;overflow:hidden"><header style="background:#102A43;color:#fff;padding:12px 16px">{head}</header>{body}{TABS(on)}</div>'

mpos = f'''<sc-if value="{{{{ closed }}}}" hint-placeholder-val="{{{{ true }}}}"><main style="flex:1;min-height:0;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:12px">{SEARCH}{CHIPS}{MSG}{PRODUCTS("repeat(2,minmax(0,1fr))")}</main><button type="button" onClick="{{{{ show }}}}" style="border:0;background:#067647;color:#fff;font:inherit;font-weight:700;font-size:17px;min-height:56px;display:flex;justify-content:space-between;align-items:center;padding:0 16px"><span>বিল দেখুন ({{{{ count }}}})</span><span>{{{{ total }}}}</span></button></sc-if>
<sc-if value="{{{{ open }}}}" hint-placeholder-val="{{{{ false }}}}"><main style="flex:1;min-height:0;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:10px;background:#fff"><button type="button" class="btn" onClick="{{{{ hide }}}}">← আরও পণ্য যোগ করুন</button>{CUST}{MSG}{CART}{PAY}</main></sc-if>'''
page("MobilePOS.dc.html","সার খাতা: মোবাইল POS",PHONE('<h1 style="margin:0;font-size:20px">নতুন বিক্রি</h1><div style="color:#D9E2EC">বাজার গুদাম</div>',mpos,"বিক্রি"),LOGIC,390,844)

mh = '<main style="flex:1;min-height:0;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:12px"><div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">'
mh += "".join(f'<div class="card" style="padding:12px"><span class="k">{k}</span><b class="{c}" style="display:block;font-size:21px">{v}</b></div>' for k,v,c in [("আজকের বিক্রি","৳48,650",""),("আজকের আদায়","৳12,300","green"),("বকেয়া পাবেন","৳1,86,400","red"),("দেনা আছে","৳3,42,000","amber")])
mh += '</div><div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px">'+"".join(f'<a class="btn" href="{h}" style="min-height:52px">{t}</a>' for t,h in [("আদায় নিন","Dues.dc.html"),("নতুন কেনা","#"),("খরচ লিখুন","#"),("রিপোর্ট","Reports.dc.html")])+'</div><div class="card" style="padding:12px"><h2 style="margin:0 0 4px">স্টক (বস্তা)</h2>'
mh += "".join(f'<div class="line" style="padding:6px 0"><span>{n}</span><b class="{c}">{v}</b></div>' for n,v,c in [("ইউরিয়া","205",""),("টিএসপি","94",""),("ডিএপি","9 · কম","red"),("এমওপি","70","")])+'</div></main>'
page("Mobile.dc.html","সার খাতা: মোবাইল হোম",PHONE('<h1 style="margin:0;font-size:22px">সার খাতা</h1><div style="color:#D9E2EC">31 ডিসেম্বর · নমুনা ডাটা</div>',mh,"হোম"),w=390,h=844)

# reports
rep = '<div class="tools">'+"".join(f'<button type="button" class="btn{" pri" if i==0 else ""}">{t}</button>' for i,t in enumerate(["দৈনিক","মাসিক","পণ্যভিত্তিক","কাস্টমারভিত্তিক","গুদামভিত্তিক","পেমেন্ট মাধ্যম","ছাড়","ফেরত ও বাতিল"]))+'</div>'
rep += '<div class="stats">'+stat("মোট বিক্রি","৳48,650","14টি মেমো")+stat("নগদ পাওয়া","৳36,150","ক্যাশ ও বিকাশ","green")+stat("বাকিতে","৳12,500","4টি মেমো","red")+stat("ছাড়","৳350","")+'</div>'
rep += '<section class="card"><h2>দৈনিক বিক্রি · 31 ডিসেম্বর (নমুনা সারি)</h2>'+table(["মেমো","সময়","কাস্টমার","স্টাফ","মোট","পেলেন","বাকি","অবস্থা"],[[1042,"1:20 PM","নগদ ক্রেতা","জাহিদ","৳5,400","৳5,400","৳0",'<span class="tag g">পরিশোধ</span>'],[1041,"12:45 PM","রহিম মিয়া","জাহিদ","৳7,000","৳2,000","৳5,000",'<span class="tag a">আংশিক</span>'],[1040,"11:05 AM","করিম শেখ","মালিক","৳2,800","৳0","৳2,800",'<span class="tag r">বাকি</span>']],(4,5,6),["মোট","","","","৳15,200","৳7,400","৳7,800",""])+'</section>'
shell("Reports.dc.html","বিক্রি রিপোর্ট","rep","বিক্রি",PERIOD+EXPORT,rep)

# dues
due = '<div class="stats">'+stat("কাস্টমারদের কাছে পাবেন","৳1,86,400","62 জন","green")+stat("সাপ্লায়ার পাবে (দেনা)","৳3,42,000","3 জন","red")+stat("নিট অবস্থান","−৳1,55,600","দেনা বেশি","red")+'</div>'
due += '<section class="card"><div class="tools" style="justify-content:space-between;margin-bottom:12px"><h2 style="margin:0">কাস্টমারের বকেয়া</h2><input aria-label="কাস্টমার খুঁজুন" placeholder="নাম বা মোবাইল" style="max-width:280px"></div>'
act = '<div class="tools" style="flex-wrap:nowrap"><button type="button" class="btn pri">আদায়</button><button type="button" class="btn">SMS</button><button type="button" class="btn">খাতা</button></div>'
due += table(["কাস্টমার","0–30 দিন","31–60","60+","মোট বকেয়া","শেষ আদায়","কাজ"],[["রহিম মিয়া","৳5,000","৳9,500","৳0",'<b class="red">৳14,500</b>',"10 ডিসে",act],["করিম শেখ","৳0","৳8,200","৳0",'<b class="red">৳8,200</b>',"28 নভে",act],["সালমা বেগম","৳3,750","৳0","৳0",'<b class="red">৳3,750</b>',"1 ডিসে",act]],(1,2,3,4))+'</section>'
due += '<section class="card"><h2>সাপ্লায়ারের দেনা</h2>'+table(["সাপ্লায়ার","মোট কেনা","পরিশোধ","দেনা","কাজ"],[[f"সাপ্লায়ার {i}",a,b,f'<b class="red">{c}</b>','<button type="button" class="btn">পেমেন্ট</button>'] for i,a,b,c in [(1,"৳8,40,000","৳6,20,000","৳2,20,000"),(2,"৳3,10,000","৳2,28,000","৳82,000"),(3,"৳1,95,000","৳1,55,000","৳40,000")]],(1,2,3),["মোট","৳13,45,000","৳10,03,000","৳3,42,000",""])+'</section>'
shell("Dues.dc.html","বকেয়া ও দেনা","due","কাস্টমারের বকেয়া",EXPORT,due)

# sms
ev = [("বিক্রি হলে","কাস্টমার",False),("বাকিতে বিক্রি হলে","কাস্টমার",True),("বকেয়া আদায় হলে","কাস্টমার",True),("বকেয়ার তাগাদা","কাস্টমার",False),("বিক্রি ফেরত বা বাতিল","কাস্টমার",False),("সাপ্লায়ারকে পেমেন্ট","সাপ্লায়ার",False),("স্টাফ খোলা / পাসওয়ার্ড রিসেট","স্টাফ",False),("দিনশেষের সারাংশ","মালিক",False),("কম স্টক","মালিক",False)]
sms = '<div class="row"><section class="card" style="flex:1 1 320px;display:flex;flex-direction:column;gap:12px"><h2 style="margin:0">BulkSMSBD সংযোগ</h2><label style="display:flex;align-items:center;gap:8px;font-weight:600"><input type="checkbox" style="width:22px;min-height:22px" checked>SMS ব্যবহার করব</label><label class="field" style="flex:none">API Key<input type="password" placeholder="আপনার অ্যাকাউন্টের key"></label><label class="field" style="flex:none">Sender ID<input placeholder="অনুমোদিত Sender ID"></label><div class="tools"><button type="button" class="btn pri">সেভ</button><button type="button" class="btn">ব্যালান্স দেখুন</button><button type="button" class="btn">টেস্ট SMS</button></div><label class="field" style="flex:none">টেমপ্লেট: বাকিতে বিক্রি<textarea rows="3">{customer}, {shop} থেকে {amount} টাকার সার নিয়েছেন। মোট বকেয়া {due} টাকা।</textarea></label><div class="k">অক্ষর ও SMS সংখ্যা এখানে দেখাবে</div></section>'
sms += '<section class="card" style="flex:2 1 420px"><h2>কোন কাজে SMS যাবে</h2>'+"".join(f'<label class="line" style="min-height:52px"><span>{t}<span class="k" style="display:block;font-size:12px">{w}কে</span></span><span class="tools"><a href="#">টেমপ্লেট</a><input type="checkbox" aria-label="{t}" {"checked" if on else ""} style="width:22px;min-height:22px"></span></label>' for t,w,on in ev)+'</section></div>'
shell("SMS.dc.html","SMS API ও নিয়ম","set","SMS API ও নিয়ম",'<span class="tag">ব্যালান্স: সংযোগের পর</span>',sms)

# staff
a = '<div class="tools" style="flex-wrap:nowrap"><button type="button" class="btn">সম্পাদনা</button><button type="button" class="btn">পাসওয়ার্ড রিসেট</button><button type="button" class="btn" style="color:#B42318">বন্ধ</button></div>'
st = '<section class="card"><h2>স্টাফ তালিকা</h2>'+table(["নাম","মোবাইল","রোল","গুদাম","অবস্থা","কাজ"],[["জাহিদ","01XXXXXXXXX","বিক্রয়কর্মী","বাজার",'<span class="tag g">চালু</span>',a],["মিনা","01XXXXXXXXX","ম্যানেজার","সব",'<span class="tag g">চালু</span>',a]])+'</section>'
perms = [("বিক্রি করতে পারবেন",1),("বাকিতে বিক্রি",1),("দাম বদলাতে পারবেন",0),("বিল বাতিল",0),("বিক্রি ফেরত",0),("ক্রয়মূল্য ও লাভ দেখা",0),("রিপোর্ট এক্সপোর্ট",0)]
st += '<div class="row"><section class="card" style="flex:1 1 320px"><h2>অনুমতি: জাহিদ</h2>'+"".join(f'<label class="line" style="min-height:48px"><span>{t}</span><input type="checkbox" {"checked" if v else ""} style="width:22px;min-height:22px"></label>' for t,v in perms)+'<label class="field" style="margin-top:12px">সর্বোচ্চ ছাড় (৳)<input value="100"></label></section>'
st += '<section class="card" style="flex:1 1 320px;display:flex;flex-wrap:wrap;gap:12px"><h2 style="flex:1 0 100%;margin:0">নতুন স্টাফ</h2><label class="field">নাম<input></label><label class="field">মোবাইল<input inputmode="tel"></label><label class="field">ইমেল (ঐচ্ছিক)<input type="email"></label><label class="field">রোল<select><option>বিক্রয়কর্মী</option><option>ম্যানেজার</option></select></label><label class="field">গুদাম<select><option>বাজার গুদাম</option><option>বাড়ির গুদাম</option></select></label><div style="flex:1 0 100%" class="k">অস্থায়ী পাসওয়ার্ড তৈরি হয়ে একবার দেখাবে। প্রথম লগইনে বদলাতে হবে।</div><button type="button" class="btn pri">অ্যাকাউন্ট খুলুন</button></section></div>'
shell("Staff.dc.html","স্টাফ ও অনুমতি","staff","স্টাফ তালিকা",'<button type="button" class="btn pri">+ নতুন স্টাফ</button>',st,h=1000)

# profile
form = lambda t, fields, b: f'<section class="card" style="flex:1 1 320px;display:flex;flex-direction:column;gap:12px"><h2 style="margin:0">{t}</h2>'+"".join(f'<label class="field" style="flex:none">{l}<input type="{y}" value="{v}"></label>' for l,y,v in fields)+f'<button type="button" class="btn pri" style="align-self:flex-start">{b}</button></section>'
pr = '<div class="row">'+form("আমার তথ্য",[("নাম","text","জাহিদ"),("ইমেল","email",""),("ছবি","file","")],"তথ্য সেভ")+form("মোবাইল নম্বর বদল",[("নতুন নম্বর","tel",""),("বর্তমান পাসওয়ার্ড","password","")],"নম্বর বদলান")+form("পাসওয়ার্ড বদল",[("পুরোনো পাসওয়ার্ড","password",""),("নতুন পাসওয়ার্ড","password",""),("আবার লিখুন","password","")],"পাসওয়ার্ড বদলান")+'</div>'
pr += '<section class="card"><h2>লগইন করা ডিভাইস</h2><div class="line"><span>এই ডিভাইস</span><span class="tag g">এখন</span></div><div class="line"><span>Android ফোন · গতকাল</span><button type="button" class="btn">লগআউট</button></div></section>'
shell("Profile.dc.html","আমার প্রোফাইল","me","",'<a class="btn" href="Main.dc.html">ড্যাশবোর্ড</a>',pr)

# canvas index
B = [("Main","ড্যাশবোর্ড",0,0,1280,1100),("POS","বিক্রি (POS)",1360,0,1280,1100),("MobilePOS","মোবাইল POS",2720,0,390,844),("Mobile","মোবাইল হোম",3190,0,390,844),
     ("Reports","রিপোর্ট",0,1220,1280,900),("Dues","বকেয়া ও দেনা",1360,1220,1280,900),("SMS","SMS সেটিংস",0,2240,1280,900),("Staff","স্টাফ",1360,2240,1280,1000),("Profile","প্রোফাইল",2720,2240,1280,900)]
boards = {}
for f,t,x,y,w,h in B:
    d = {"x":x,"y":y,"w":w,"h":h,"title":t}
    if w==1280: d["expand"]="fill"
    if f.endswith("POS"): d["is_interactive"]=True
    boards[f+".dc.html"]=d
OUT.joinpath("canvas.json").write_text(json.dumps({"v":3,"createdOnFiles":{"v":1,"at":"2026-12-31T07:40:00Z"},"title":"সার খাতা: UI ডিজাইন","launch":{"view":"canvas"},"pages":[],"boards":boards,"order":list(boards),"notes":{},"designSystems":[]},ensure_ascii=False),encoding="utf-8")
