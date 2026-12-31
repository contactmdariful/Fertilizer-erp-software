import os, requests, uuid, datetime as dt
# Demo data for the emulator test only.
B=os.environ.get('API','http://127.0.0.1:8000/api/')
s=requests.Session(); s.trust_env=False; s.headers['Accept']='application/json'
s.headers['Authorization']='Bearer '+s.post(B+'login',json={'mobile':os.environ['OWNER_MOBILE'],'password':os.environ['OWNER_PASSWORD']}).json()['token']
def p(u,d):
    r=s.post(B+u,json=d)
    assert r.ok,(u,r.status_code,r.text[:300]); return r.json()
u=lambda:str(uuid.uuid4()); day=lambda n:(dt.date.today()-dt.timedelta(days=n)).isoformat()
p('settings/shop',{'shop_name':'হাতমি সার ঘর','shop_address':'কলেজ রোড, বাজার','shop_mobile':'01700000000','memo_footer':'ধন্যবাদ, আবার আসবেন','memo_size':'80'})
p('warehouses',{'name':'বাজার গুদাম'})
for name,brand,bag,cost in [('ইউরিয়া','BCIC',1350,1250),('টিএসপি','BADC',1350,1240),('এমওপি','BADC',1000,920),('ডিএপি','BADC',1050,970)]:
    p('products',{'name':name,'brand':brand,'variants':[{'label':'50 কেজি','kind':'pack','weight_kg':50,'sale_price':bag,'wholesale_price':bag-20,'low_stock':20},
      {'label':'খোলা','kind':'loose','sale_price':round(bag/50+2),'low_stock':50},{'label':'5 কেজি','kind':'pack','weight_kg':5,'sale_price':bag//10+10,'low_stock':10}]})
v={(x['product'],x['label']):x['id'] for x in s.get(B+'variants').json()}
p('moves',{'uuid':u(),'type':'deposit','to_account_id':1,'amount':800000})
sup=[p('parties',{'type':'supplier','name':n,'mobile':m})['id'] for n,m in [('রহমান ট্রেডার্স','01811111111'),('বিসিআইসি ডিলার পয়েন্ট','01822222222')]]
for i,(name,q,c) in enumerate([('ইউরিয়া',200,1250),('টিএসপি',120,1240),('এমওপি',80,920),('ডিএপি',15,970)]):
    p('purchases',{'uuid':u(),'party_id':sup[i%2],'warehouse_id':1,'date':day(110),'invoice_no':f'CH-{101+i}','items':[{'variant_id':v[(name,'50 কেজি')],'qty':q,'price':c}],'transport':1500,'expense_account_id':1,'paid':q*c//2,'account_id':1})
p('stock-ops/repack',{'uuid':u(),'warehouse_id':1,'from_variant_id':v[('ইউরিয়া','50 কেজি')],'to_variant_id':v[('ইউরিয়া','খোলা')],'from_qty':5,'to_qty':250})
p('transfers',{'uuid':u(),'from_warehouse_id':1,'to_warehouse_id':2,'items':[{'variant_id':v[('ইউরিয়া','50 কেজি')],'qty':40}]})
cust=[p('parties',{'type':'customer','name':n,'mobile':m,'address':a,'credit_limit':100000})['id'] for n,m,a in [('মোঃ করিম উদ্দিন','01911111111','উত্তর পাড়া'),('আব্দুল জলিল','01922222222','চর এলাকা'),('সুফিয়া বেগম','01933333333','স্টেশন রোড'),('নিরঞ্জন চন্দ্র','01944444444','হাট খোলা')]]
ureaB=v[('ইউরিয়া','50 কেজি')]; tsp=v[('টিএসপি','50 কেজি')]; loose=v[('ইউরিয়া','খোলা')]
p('sales',{'uuid':u(),'warehouse_id':1,'party_id':cust[0],'date':day(95),'items':[{'variant_id':ureaB,'qty':6,'price':1350}],'payments':[]})
for n,(c,items,paid) in enumerate([(cust[1],[(ureaB,4,1350),(tsp,2,1350)],3000),(None,[(loose,7.5,29)],None),(cust[2],[(tsp,10,1350)],0),(None,[(ureaB,2,1350)],None),(cust[3],[(ureaB,8,1350)],10800),(None,[(tsp,1,1350)],None)]):
    total=sum(q*pr for _,q,pr in items); pay=total if paid is None else paid
    p('sales',{'uuid':u(),'warehouse_id':1,'party_id':c,'date':day(max(0,5-n)),'items':[{'variant_id':a,'qty':q,'price':pr} for a,q,pr in items],'payments':[{'account_id':1 if n%3 else 2,'amount':pay}] if pay else []})
p('payments',{'uuid':u(),'party_id':cust[2],'account_id':2,'amount':5000})
p('expenses',{'uuid':u(),'category':'দোকান ভাড়া','account_id':1,'amount':8000})
p('held',{'warehouse_id':1,'label':'জলিল ভাই','data':{'uuid':u(),'items':[{'variant_id':tsp,'name':'টিএসপি · 50 কেজি','kind':'pack','qty':2,'price':1350,'stock':50}],'payments':[]}})
p('staff',{'name':'রানা','mobile':'01755555555','role':'seller','warehouse_ids':[1]})
p('backups',{})
print('seeded')
