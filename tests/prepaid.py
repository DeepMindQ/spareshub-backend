import tempfile,subprocess,json,urllib.request,urllib.error,time,socket,hmac,hashlib,base64,sqlite3,os
from pathlib import Path
import shutil
source = Path(__file__).resolve().parents[1]
php = os.environ.get('PHP', 'php')
with tempfile.TemporaryDirectory() as tmp:
 root=Path(tmp)/'fixture'
 for directory in ['public_html','private']:
  shutil.copytree(source/directory,root/directory,ignore=shutil.ignore_patterns('config.local.php','*.sqlite','*.db','img'))
 db=sqlite3.connect(tmp+'/qa.sqlite');db.executescript((root/'private/schema.sqlite.sql').read_text())
 db.execute("insert into users(name,role) values ('fixture','admin')")
 for i in (1,2):db.execute("insert into orders(order_no,user_id,total,razorpay_order_id) values (?,1,300,?)",('FD'+str(i),'order_'+str(i)))
 db.commit()
 cfg=root/'private/config.local.php';cfg.write_text("<?php return ['db'=>['driver'=>'sqlite','sqlite'=>'"+tmp+"/qa.sqlite'],'razorpay'=>['webhook_secret'=>'fixture']];")
 env={**os.environ,'FIXIT_JWT_SECRET':'fixture-'*8}
 tok=subprocess.check_output([php,'-r',"require 'private/bootstrap.php';echo jwt_sign(['uid'=>1]);"],cwd=root,env=env).decode()
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 proc=subprocess.Popen([php,'-S',f'127.0.0.1:{port}','-t','public_html'],env=env,cwd=root,stderr=subprocess.DEVNULL)
 def post(route,d,method='POST',hook=False):
  raw=json.dumps(d).encode(); headers={'Authorization':'Bearer '+tok,'Content-Type':'application/json'}
  if hook:headers['X-Razorpay-Signature']=hmac.new(b'fixture',raw,hashlib.sha256).hexdigest()
  req=urllib.request.Request(f'http://127.0.0.1:{port}/api/index.php?r='+route,data=raw,method=method,headers=headers)
  try:r=urllib.request.urlopen(req)
  except urllib.error.HTTPError as e:r=e
  return r.status,json.loads(r.read())
 def cap(i,amt):return post('pay/webhook',{'event':'payment.captured','payload':{'payment':{'entity':{'id':'pay_fixture','order_id':'order_'+str(i),'amount':amt,'currency':'INR','status':'captured'}}}},hook=True)
 try:
  time.sleep(.3)
  assert post('orders',{'items':[{'pid':'P01','seller':'s1','cond':'OEM','qty':1}],'pay':'cod'})[0]==422
  assert post('orders',{'items':[{'pid':'P01','seller':'s1','cond':'OEM','qty':1}],'pay':'upi'})[0]==503
  assert db.execute('select count(*) from orders').fetchone()[0]==2
  assert post('admin/orders/1',{'order_status':'shipped'},'PUT')[0]==409
  assert post('admin/orders/1',{'payment_status':'paid'},'PUT')[0]==422
  assert cap(1,100)[0]==409
  assert cap(1,30000)[0]==200 and cap(1,30000)[0]==200
  assert db.execute("select count(*) from order_events where status='confirmed'").fetchone()[0]==1
  assert post('admin/orders/1',{'order_status':'packed'},'PUT')[0]==200
  assert post('admin/orders/2',{'order_status':'cancelled'},'PUT')[0]==200
  assert cap(2,30000)[0]==200 and db.execute("select order_status,payment_status from orders where id=2").fetchone()==('cancelled','review')
  print('PASS: COD rejected; unpaid shipment blocked; manual payment override blocked; incorrect capture rejected; signed capture confirmed; replay deduplicated; paid order packed; late capture held for review.')
 finally:proc.terminate();proc.wait();cfg.unlink()
