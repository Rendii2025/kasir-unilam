<?php
require_once __DIR__ . '/config.php';
function rupiah($a):string{return 'Rp '.number_format((float)$a,0,',','.');}
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
try{
 $pdo->exec("CREATE TABLE IF NOT EXISTS pesanan_online (id INT AUTO_INCREMENT PRIMARY KEY, kode_pesanan VARCHAR(50), nama VARCHAR(100), no_hp VARCHAR(20), alamat TEXT, catatan TEXT, metode_bayar VARCHAR(20), items TEXT, subtotal DECIMAL(12,2) DEFAULT 0, diskon DECIMAL(12,2) DEFAULT 0, total_bayar DECIMAL(12,2) DEFAULT 0, status VARCHAR(20) DEFAULT 'Baru', tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
}catch(Throwable $ex){}
$pesan=''; $kodeBaru='';
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='pesan_online'){
 $nama=trim($_POST['nama']??''); $hp=trim($_POST['no_hp']??''); $alamat=trim($_POST['alamat']??''); $metode=$_POST['metode_bayar']??'Tunai'; $catatan=trim($_POST['catatan']??'');
 $cart=json_decode($_POST['cart_json']??'[]',true);
 if($nama===''||$hp===''||$alamat===''||empty($cart)){ $pesan='Lengkapi nama, no HP, alamat, dan pilih minimal 1 barang.'; }
 else{
  $subtotal=0; $itemsText=[];
  foreach($cart as $c){ $s=$pdo->prepare("SELECT * FROM barang WHERE id=?"); $s->execute([(int)$c['id']]); $b=$s->fetch(); if(!$b) continue; $sub=$b['harga']*(int)$c['qty']; $subtotal+=$sub; $itemsText[]=$b['nama'].' x '.(int)$c['qty'].' = '.rupiah($sub); }
  if($subtotal<=0){ $pesan='Barang tidak ditemukan.'; }
  else{
   $diskon=$subtotal>=100000?$subtotal*0.10:0; $total=$subtotal-$diskon; $kode='ONL-'.date('YmdHis').'-'.random_int(100,999);
   $pdo->prepare("INSERT INTO pesanan_online (kode_pesanan,nama,no_hp,alamat,catatan,metode_bayar,items,subtotal,diskon,total_bayar,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute([$kode,$nama,$hp,$alamat,$catatan,$metode,implode("\n",$itemsText),$subtotal,$diskon,$total,'Baru']);
   foreach($cart as $c){ $pdo->prepare("UPDATE barang SET stok=GREATEST(0,stok-?) WHERE id=?")->execute([(int)$c['qty'],(int)$c['id']]); }
   $kodeBaru=$kode; $pesan='PESANAN BERHASIL! Kode: '.$kode.' | Total: '.rupiah($total).' | Tunggu WA dari admin ya.';
  }
 }
}
$barang=$pdo->query("SELECT * FROM barang WHERE stok>0 ORDER BY kategori ASC, nama ASC")->fetchAll();
$kategoriList=['Makanan','Minuman','ATK','Snack','Lainnya'];
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pesan Online - Kasir UNILAM</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box} body{font-family:'Plus Jakarta Sans',system-ui,sans-serif;background:#EEF5FB;margin:0;color:#1e293b}
.topbar{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.92);backdrop-filter:blur(12px);border-bottom:1px solid #dbeafe}
.topbar-in{max-width:1120px;margin:auto;padding:10px 16px;display:flex;align-items:center;justify-content:space-between}
.logo{display:flex;gap:11px;align-items:center}.logo img{width:48px;height:48px;object-fit:contain;background:#fff;padding:4px;border-radius:12px;border:1px solid #dbeafe}
.logo b{font-size:18px;line-height:1;color:#0B4F8A}.logo small{color:#64748b;font-size:12px}
.topbar a{font-size:13px;font-weight:700;color:#0B4F8A;text-decoration:none;background:#E0F0FF;padding:8px 12px;border-radius:999px}
.hero{max-width:1120px;margin:16px auto 0;padding:0 16px}
.hero-card{background:linear-gradient(135deg,#0B4F8A,#0B6FC2 45%,#0E8A8A);color:#fff;border-radius:24px;padding:24px;display:flex;justify-content:space-between;gap:16px;overflow:hidden;position:relative;box-shadow:0 16px 30px rgba(11,79,138,.30)}
.hero-card:after{content:'🍔';position:absolute;right:16px;bottom:-20px;font-size:110px;opacity:.18;transform:rotate(-8deg)}
.hero-logo{width:58px;height:58px;object-fit:contain;background:#fff;padding:6px;border-radius:16px;box-shadow:0 8px 20px rgba(0,0,0,.15)}
.hero h1{margin:12px 0 6px;font-size:32px;line-height:1.05;letter-spacing:-.5px}.hero p{margin:0;opacity:.95;font-size:14px;max-width:520px}
.pill{background:#fff;color:#0B4F8A;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:800;display:inline-block}
.promo{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.promo span{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);padding:7px 10px;border-radius:999px;font-size:12px;font-weight:700}
.shop{max-width:1120px;margin:0 auto;padding:16px}
.search-wrap{display:flex;gap:10px;margin:10px 0}.search-wrap input{flex:1;padding:13px 16px;border:1px solid #bfdbfe;border-radius:14px;background:#fff;font-size:14px;outline:none}.search-wrap input:focus{border-color:#0B6FC2;box-shadow:0 0 0 4px #dbeafe}
.badge-buka{background:#0B4F8A;color:#fff;padding:12px 14px;border-radius:12px;font-weight:800;font-size:13px;white-space:nowrap}
.cat-bar{display:flex;gap:8px;flex-wrap:wrap;margin:6px 0 16px}.cat-bar button{padding:9px 16px;border-radius:999px;border:1px solid #bfdbfe;background:#fff;cursor:pointer;font-weight:700;font-size:13px;color:#0B4F8A}.cat-bar button.active{background:#0B4F8A;color:#fff;border-color:#0B4F8A}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:14px}
.card{background:#fff;border-radius:18px;padding:14px;box-shadow:0 4px 18px rgba(11,79,138,.06);display:flex;flex-direction:column;transition:.2s;border:1px solid #eff6ff}.card:hover{transform:translateY(-4px);box-shadow:0 14px 28px rgba(11,79,138,.15)}
.card .thumb{height:110px;border-radius:14px;display:block;overflow:hidden;padding:0;background:linear-gradient(135deg,#EFF6FF,#E0F2FE)}
.card .thumb img{width:100%;height:100%;object-fit:cover;display:block}
.card .thumb .emoji{height:100%;display:grid;place-items:center;font-size:48px}
.card h3{margin:10px 0 2px;font-size:16px}.card small{color:#94a3b8}.price{font-weight:800;color:#0B6FC2;font-size:19px;margin:8px 0}
.badge-stok{background:#dcfce7;color:#166534;padding:4px 9px;border-radius:999px;font-size:11px;font-weight:700}
.qty-row{display:flex;gap:8px;align-items:center;margin-top:auto}.qty-row button.qty{width:34px;height:34px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;font-size:19px;cursor:pointer;font-weight:800}.qty-row b{min-width:24px;text-align:center}
.btn-add{margin-left:auto;background:#0B4F8A;color:#fff;border:none;padding:10px 13px;border-radius:11px;cursor:pointer;font-weight:800;font-size:13px}
.alert{margin-top:14px;background:#dcfce7;padding:14px 16px;border-radius:14px;border:1px solid #bbf7d0}
.cart-bar{position:fixed;left:50%;transform:translateX(-50%);bottom:16px;width:calc(100% - 24px);max-width:1120px;background:#0B2F4A;color:#fff;border-radius:18px;padding:14px 16px;z-index:99;box-shadow:0 18px 40px rgba(0,0,0,.3);cursor:pointer}
.cart-bar-top{display:flex;justify-content:space-between;align-items:center;gap:10px}.cart-bar b{font-size:16px}.cart-bar small{opacity:.7}
.cart-panel{display:none;margin-top:14px;background:#fff;color:#1e293b;border-radius:14px;padding:14px;max-height:60vh;overflow:auto}.cart-panel.open{display:block}
.cart-item{display:flex;justify-content:space-between;font-size:14px;padding:8px 0;border-bottom:1px dashed #e2e8f0}
.tot-row{display:flex;justify-content:space-between;margin-top:6px}.tot-row.total{font-size:18px;border-top:1px solid #eee;padding-top:8px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}.form-grid input,.form-grid select{width:100%;padding:12px;border:1px solid #e2e8f0;border-radius:12px;font-size:14px}.form-grid .full{grid-column:1/-1}
.btn-order{background:#0B6FC2;color:#fff;border:none;padding:13px;border-radius:12px;font-weight:800;cursor:pointer;width:100%;font-size:15px;margin-top:10px}.btn-wa{background:#25D366;color:#fff;padding:12px;border-radius:12px;font-weight:800;width:100%;font-size:14px;text-decoration:none;display:block;text-align:center;margin-top:8px}
@media(max-width:600px){.form-grid{grid-template-columns:1fr}.hero h1{font-size:26px}.badge-buka{display:none}}
</style></head><body>

<div class="topbar"><div class="topbar-in"><div class="logo"><img src="assets/logo-unilam.png" alt="Logo UNILAM"><div><b>Kasir UNILAM</b><br><small>Pesan Online • Tanpa Antri</small></div></div><a href="index.php">Login Admin →</a></div></div>

<div class="hero"><div class="hero-card"><div>
<div style="display:flex;align-items:center;gap:10px"><img src="assets/logo-unilam.png" class="hero-logo" alt="Logo UNILAM"><span class="pill">🛍️ PESAN ONLINE — BUKA HARI INI</span></div>
<h1>Pesan Enak,<br>Tanpa Antri.</h1><p>Stok real-time dari toko. Diskon 10% otomatis kalau belanja ≥ Rp 100.000.</p>
<div class="promo"><span>⚡ Siap 5-10 Menit</span><span>💵 COD / Transfer / QRIS</span><span>🎁 Diskon 10%</span></div>
</div></div></div>

<div class="shop">
<?php if($pesan): ?><div class="alert"><b><?=e($pesan)?></b><?php if($kodeBaru): ?><br><small>Simpan kode ini untuk cek pesanan ke admin. Nanti admin akan hubungi via WA.</small><?php endif; ?></div><?php endif; ?>
<div class="search-wrap"><input id="cari" placeholder="🔍 Cari makanan, minuman, snack..."><span class="badge-buka">⏰ Buka • Ready</span></div>
<div class="cat-bar"><button class="active" data-kat="">Semua</button><?php foreach($kategoriList as $k): ?><button data-kat="<?=$k?>"><?=$k?></button><?php endforeach; ?></div>
<div class="grid">
<?php foreach($barang as $b): $emoji=$b['kategori']==='Minuman'?'🥤':($b['kategori']==='Makanan'?'🍔':($b['kategori']==='Snack'?'🍿':($b['kategori']==='ATK'?'✏️':'📦'))); ?>
<div class="card" data-kat="<?=e($b['kategori'])?>" data-id="<?=(int)$b['id']?>" data-nama="<?=e($b['nama'])?>" data-harga="<?=(float)$b['harga']?>">
<div class="thumb">
  <?php if(!empty($b['gambar'])): ?>
    <img src="<?=e($b['gambar'])?>">
  <?php else: ?>
    <div class="emoji"><?=$emoji?></div>
  <?php endif; ?>
</div><h3><?=e($b['nama'])?></h3><small><?=e($b['kategori'])?> • Kode: <?=e($b['kode'])?></small><div style="margin-top:8px"><span class="badge-stok">● Stok: <?=(int)$b['stok']?></span></div><div class="price"><?=rupiah($b['harga'])?></div>
<div class="qty-row"><button type="button" class="qty" onclick="ubahQty(this,-1)">−</button><b class="qty-val">0</b><button type="button" class="qty" onclick="ubahQty(this,1)">+</button><button type="button" onclick="tambahKeranjang(this)" class="btn-add">+ Keranjang</button></div>
</div>
<?php endforeach; ?>
<?php if(!$barang): ?><p>Belum ada barang yang ready stok.</p><?php endif; ?>
</div>
<div style="height:110px"></div>
</div>

<div class="cart-bar" id="cartBar">
<div class="cart-bar-top" onclick="toggleCart(event)"><div>🛒 <b>Lihat Keranjang</b> • <span id="jmlItem">0 item</span><br><small>Klik untuk buka / tutup</small></div><div style="text-align:right"><b id="totalTxtBar">Rp 0</b><br><small>Total Bayar</small></div><div style="background:#0B6FC2;width:36px;height:36px;border-radius:50%;display:grid;place-items:center" id="panah">▼</div></div>
<div class="cart-panel" id="cartPanel" onclick="event.stopPropagation()">
<div id="listKeranjang"><p style="color:#888;margin:0">Belum ada barang. Klik + Keranjang dulu.</p></div>
<div class="tot-row"><span>Subtotal</span><b id="subTotalTxt">Rp 0</b></div>
<div class="tot-row"><span>Diskon (10% jika ≥ Rp 100.000)</span><b id="diskonTxt">Rp 0</b></div>
<div class="tot-row total"><span>Total Bayar</span><b id="totalTxt" style="color:#0B6FC2">Rp 0</b></div>
<form method="post" onsubmit="return siapkanCheckout()">
<input type="hidden" name="aksi" value="pesan_online"><input type="hidden" name="cart_json" id="cartJson">
<div class="form-grid">
<input name="nama" required placeholder="Nama Kamu *">
<input name="no_hp" required placeholder="No. WA * (08...)">
<input name="alamat" required placeholder="Alamat / Kelas / Ruangan *" class="full">
<select name="metode_bayar" id="metodeBayar" onchange="gantiInfoBayar()">
  <option value="Tunai">💵 Bayar di Tempat (COD)</option>
  <option value="Transfer">🏦 Transfer</option>
  <option value="QRIS">📱 QRIS</option>
</select>
<div id="infoBayar" style="grid-column:1/-1;display:none;background:#EFF6FF;border:1px solid #BFDBFE;border-radius:12px;padding:12px;font-size:13px;line-height:1.6"></div>
<input name="catatan" placeholder="Catatan: misal pedas, tanpa es, dll">
</div>
<button class="btn-order" type="submit">✅ Pesan Sekarang</button>
</form>
<a class="btn-wa" id="waBtn" href="#" target="_blank" style="display:none">💬 Atau Pesan Lewat WhatsApp</a>
</div>
</div>

<script>
let cart={};
function toggleCart(e){ let p=document.getElementById('cartPanel'); p.classList.toggle('open'); document.getElementById('panah').textContent=p.classList.contains('open')?'▲':'▼'; }
function ubahQty(btn,delta){ let card=btn.closest('.card'); let valEl=card.querySelector('.qty-val'); let v=parseInt(valEl.textContent||'0',10)+delta; if(v<0)v=0; valEl.textContent=v; }
function tambahKeranjang(btn){ let card=btn.closest('.card'); let id=card.dataset.id; let qty=parseInt(card.querySelector('.qty-val').textContent||'0',10); if(qty<=0) qty=1; cart[id]={id:parseInt(id),nama:card.dataset.nama,harga:parseFloat(card.dataset.harga),qty:(cart[id]?.qty||0)+qty}; card.querySelector('.qty-val').textContent=0; renderCart(); document.getElementById('cartPanel').classList.add('open'); document.getElementById('panah').textContent='▲'; }
function hapusItem(id){ delete cart[id]; renderCart(); }
function renderCart(){
 let list=document.getElementById('listKeranjang'); let keys=Object.keys(cart); let sub=0; let jml=0;
 if(!keys.length){ list.innerHTML='<p style="color:#888;margin:0">Belum ada barang.</p>'; }
 else{ list.innerHTML=keys.map(id=>{ let it=cart[id]; let s=it.harga*it.qty; sub+=s; jml+=it.qty; return `<div class="cart-item"><span>${it.nama} x ${it.qty}</span><span>Rp ${s.toLocaleString('id-ID')} <button type="button" onclick="hapusItem(${id})" style="border:none;background:none;cursor:pointer">❌</button></span></div>`; }).join(''); }
 let diskon=sub>=100000?sub*0.10:0; let total=sub-diskon;
 document.getElementById('subTotalTxt').textContent='Rp '+sub.toLocaleString('id-ID');
 document.getElementById('diskonTxt').textContent='Rp '+diskon.toLocaleString('id-ID');
 document.getElementById('totalTxt').textContent='Rp '+total.toLocaleString('id-ID');
 document.getElementById('totalTxtBar').textContent='Rp '+total.toLocaleString('id-ID');
 document.getElementById('jmlItem').textContent=jml+' item';
 let teks='Halo Kasir UNILAM, saya mau pesan:%0A'+keys.map(id=>{let it=cart[id]; return '- '+it.nama+' x '+it.qty+' = Rp '+(it.harga*it.qty).toLocaleString('id-ID');}).join('%0A')+'%0A Total: Rp '+total.toLocaleString('id-ID');
 let wa=document.getElementById('waBtn'); wa.href='https://wa.me/089?text='+teks; wa.style.display=keys.length?'block':'none';
}
function siapkanCheckout(){ let keys=Object.keys(cart); if(!keys.length){ alert('Pilih barang dulu!'); return false; } document.getElementById('cartJson').value=JSON.stringify(Object.values(cart)); return true; }
document.querySelectorAll('.cat-bar button').forEach(btn=>{ btn.addEventListener('click',()=>{ document.querySelectorAll('.cat-bar button').forEach(b=>b.classList.remove('active')); btn.classList.add('active'); filterProduk(); }); });
document.getElementById('cari').addEventListener('input',filterProduk);
function filterProduk(){ let kat=document.querySelector('.cat-bar button.active')?.dataset.kat||''; let q=(document.getElementById('cari').value||'').toLowerCase(); document.querySelectorAll('.card').forEach(c=>{ let okKat=!kat||c.dataset.kat===kat; let okQ=!q||c.dataset.nama.toLowerCase().includes(q); c.style.display=(okKat&&okQ)?'flex':'none'; }); }
function gantiInfoBayar(){
  let m = document.getElementById('metodeBayar').value;
  let box = document.getElementById('infoBayar');
  if(m==='Transfer'){
    box.style.display='block';
    box.innerHTML = '<b>🏦 Transfer Bank</b><br>BCA: <b>1234567890</b> a.n. Kasir UNILAM<br>BRI: <b>0987654321</b> a.n. Kasir UNILAM<br><br><b>Klik buat buka M-Banking kamu:</b><br>'
    + '<a href="https://play.google.com/store/apps/details?id=com.bca" target="_blank" style="display:inline-block;background:#0B4F8A;color:#fff;padding:9px 12px;border-radius:10px;text-decoration:none;font-weight:800;margin:4px 4px 0 0">Buka BCA Mobile</a>'
    + '<a href="https://play.google.com/store/apps/details?id=com.bri.brimo" target="_blank" style="display:inline-block;background:#0E7C7B;color:#fff;padding:9px 12px;border-radius:10px;text-decoration:none;font-weight:800;margin:4px 4px 0 0">Buka BRImo</a>'
    + '<br><small>Abis itu ketik nomor rekening di atas manual ya, terus kirim bukti ke WA admin.</small>';
  } else if(m==='QRIS'){
    box.style.display='block';
    box.innerHTML = '<b>📱 Pembayaran QRIS</b><br>Nama QRIS: <b>Kasir UNILAM</b><br><br><b>Klik buat buka dompet kamu:</b><br>'
    + '<a href="https://play.google.com/store/apps/details?id=com.gojek.app" target="_blank" style="display:inline-block;background:#00AA13;color:#fff;padding:9px 12px;border-radius:10px;text-decoration:none;font-weight:800;margin:4px 4px 0 0">Buka GoPay</a>'
    + '<a href="https://play.google.com/store/apps/details?id=id.dana" target="_blank" style="display:inline-block;background:#108EE9;color:#fff;padding:9px 12px;border-radius:10px;text-decoration:none;font-weight:800;margin:4px 4px 0 0">Buka Dana</a>'
    + '<a href="https://play.google.com/store/apps/details?id=ovo.id" target="_blank" style="display:inline-block;background:#4C2A85;color:#fff;padding:9px 12px;border-radius:10px;text-decoration:none;font-weight:800;margin:4px 4px 0 0">Buka OVO</a>'
    + '<br><small>Terus pilih Scan / QRIS di aplikasinya.</small>';
  } else {
    box.style.display='none';
  }
}
</script>
</body></html>