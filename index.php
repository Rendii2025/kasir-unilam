<?php
session_start();
require_once __DIR__ . '/config.php';
const BATAS_DISKON=100000; const PERSEN_DISKON=10; const BATAS_STOK_MENIPIS=5; const DISKON_MEMBER=5;
function rupiah($a):string{return 'Rp '.number_format((float)$a,0,',','.');}
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function redirect($p='dashboard'):void{header('Location: index.php?page='.urlencode($p));exit;}
function isAdmin():bool{return ($_SESSION['role']??'')==='admin';}

// ===== AUTO MIGRASI =====
try{
 $pdo->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) UNIQUE, password VARCHAR(255), nama VARCHAR(100), role ENUM('admin','kasir') DEFAULT 'kasir', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS members (id INT AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100), no_hp VARCHAR(20) DEFAULT '', poin INT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS stok_opname (id INT AUTO_INCREMENT PRIMARY KEY, barang_id INT, nama_barang VARCHAR(120), stok_sistem INT, stok_fisik INT, selisih INT, keterangan VARCHAR(255), tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS pesanan_online (id INT AUTO_INCREMENT PRIMARY KEY, kode_pesanan VARCHAR(50), nama VARCHAR(100), no_hp VARCHAR(20), alamat TEXT, catatan TEXT, metode_bayar VARCHAR(20), items TEXT, subtotal DECIMAL(12,2) DEFAULT 0, diskon DECIMAL(12,2) DEFAULT 0, total_bayar DECIMAL(12,2) DEFAULT 0, status VARCHAR(20) DEFAULT 'Baru', tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 $pdo->exec("CREATE TABLE IF NOT EXISTS transaksi (id INT AUTO_INCREMENT PRIMARY KEY, nomor_transaksi VARCHAR(50), subtotal DECIMAL(12,2) DEFAULT 0, diskon DECIMAL(12,2) DEFAULT 0, total_bayar DECIMAL(12,2) DEFAULT 0, uang_diterima DECIMAL(12,2) DEFAULT 0, kembalian DECIMAL(12,2) DEFAULT 0, tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 $cols=$pdo->query("SHOW COLUMNS FROM barang")->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array('kategori',$cols)) $pdo->exec("ALTER TABLE barang ADD COLUMN kategori VARCHAR(50) DEFAULT 'Lainnya'");
 if(!in_array('harga_modal',$cols)) $pdo->exec("ALTER TABLE barang ADD COLUMN harga_modal DECIMAL(12,2) DEFAULT 0");
 // === TAMBAHAN GAMBAR ===
 if(!in_array('gambar',$cols)) $pdo->exec("ALTER TABLE barang ADD COLUMN gambar VARCHAR(255) NULL AFTER stok");
 $colsT=$pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array('metode_bayar',$colsT)) $pdo->exec("ALTER TABLE transaksi ADD COLUMN metode_bayar VARCHAR(20) DEFAULT 'Tunai'");
 if(!in_array('member_id',$colsT)) $pdo->exec("ALTER TABLE transaksi ADD COLUMN member_id INT DEFAULT NULL");
 if(!in_array('nama_member',$colsT)) $pdo->exec("ALTER TABLE transaksi ADD COLUMN nama_member VARCHAR(100) DEFAULT ''");
 $colsD=$pdo->query("SHOW COLUMNS FROM detail_transaksi")->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array('harga_modal',$colsD)) $pdo->exec("ALTER TABLE detail_transaksi ADD COLUMN harga_modal DECIMAL(12,2) DEFAULT 0");
 if((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()===0){
  $pdo->prepare("INSERT INTO users (username,password,nama,role) VALUES (?,?,?,?)")->execute(['admin',password_hash('admin123',PASSWORD_DEFAULT),'Administrator','admin']);
  $pdo->prepare("INSERT INTO users (username,password,nama,role) VALUES (?,?,?,?)")->execute(['kasir',password_hash('kasir123',PASSWORD_DEFAULT),'Kasir Toko','kasir']);
 }
 if((int)$pdo->query("SELECT COUNT(*) FROM members")->fetchColumn()===0){
  $pdo->prepare("INSERT INTO members (nama,no_hp) VALUES (?,?)")->execute(['Pelanggan Umum','-']);
  $pdo->prepare("INSERT INTO members (nama,no_hp) VALUES (?,?)")->execute(['Budi Santoso','08123456789']);
 }
}catch(Throwable $e){}

$page=$_GET['page']??'dashboard'; $pesan=$_SESSION['pesan']??''; unset($_SESSION['pesan']); $userLogin=$_SESSION['user']??null;

// ===== 9. BACKUP & RESTORE (sebelum HTML) =====
if($page==='backup' && isAdmin()){
 if(($_GET['aksi']??'')==='download'){
  $data=['barang'=>$pdo->query("SELECT * FROM barang")->fetchAll(),'transaksi'=>$pdo->query("SELECT * FROM transaksi")->fetchAll(),'detail_transaksi'=>$pdo->query("SELECT * FROM detail_transaksi")->fetchAll(),'members'=>$pdo->query("SELECT * FROM members")->fetchAll(),'users'=>$pdo->query("SELECT id,username,nama,role FROM users")->fetchAll(),'opname'=>$pdo->query("SELECT * FROM stok_opname")->fetchAll(),'exported_at'=>date('Y-m-d H:i:s')];
  header('Content-Type: application/json'); header('Content-Disposition: attachment; filename="backup-kasir-'.date('Ymd-His').'.json"'); echo json_encode($data,JSON_PRETTY_PRINT); exit;
 }
 if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='restore' && isset($_FILES['file_backup'])){
  try{ $json=json_decode(file_get_contents($_FILES['file_backup']['tmp_name']),true); if(!$json||!isset($json['barang'])) throw new Exception('File tidak valid');
   $pdo->beginTransaction();
   $pdo->exec("DELETE FROM detail_transaksi"); $pdo->exec("DELETE FROM transaksi"); $pdo->exec("DELETE FROM barang"); $pdo->exec("DELETE FROM members");
   foreach($json['barang'] as $b){ $pdo->prepare("INSERT INTO barang (id,kode,nama,kategori,harga,harga_modal,stok) VALUES (?,?,?,?,?,?,?)")->execute([$b['id'],$b['kode'],$b['nama'],$b['kategori']??'Lainnya',$b['harga'],$b['harga_modal']??0,$b['stok']]); }
   foreach($json['members']??[] as $m){ $pdo->prepare("INSERT INTO members (id,nama,no_hp,poin) VALUES (?,?,?,?)")->execute([$m['id'],$m['nama'],$m['no_hp']??'', $m['poin']??0]); }
   foreach($json['transaksi']??[] as $t){ $pdo->prepare("INSERT INTO transaksi (id,nomor_transaksi,subtotal,diskon,total_bayar,uang_diterima,kembalian,tanggal,metode_bayar,member_id,nama_member) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute([$t['id'],$t['nomor_transaksi'],$t['subtotal'],$t['diskon'],$t['total_bayar'],$t['uang_diterima'],$t['kembalian'],$t['tanggal'],$t['metode_bayar']??'Tunai',$t['member_id']??null,$t['nama_member']??'']); }
   foreach($json['detail_transaksi']??[] as $d){ $pdo->prepare("INSERT INTO detail_transaksi (transaksi_id,barang_id,nama_barang,harga,harga_modal,jumlah,subtotal) VALUES (?,?,?,?,?,?,?)")->execute([$d['transaksi_id'],$d['barang_id'],$d['nama_barang'],$d['harga'],$d['harga_modal']??0,$d['jumlah'],$d['subtotal']]); }
   $pdo->commit(); $_SESSION['pesan']='Restore berhasil! Data sudah dikembalikan.'; }catch(Throwable $ex){ if($pdo->inTransaction()) $pdo->rollBack(); $_SESSION['pesan']='Restore gagal: file tidak valid.'; }
  redirect('backup');
 }
}

// LOGIN / LOGOUT
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='login'){
 $s=$pdo->prepare("SELECT * FROM users WHERE username=?"); $s->execute([trim($_POST['username']??'')]); $akun=$s->fetch();
 if($akun && password_verify($_POST['password']??'', $akun['password'])){ $_SESSION['user']=$akun['nama']; $_SESSION['role']=$akun['role']; $_SESSION['pesan']='Selamat datang, '.$akun['nama']; redirect('dashboard'); }
 $_SESSION['pesan']='Username / password salah!'; redirect('login');
}
if($page==='logout'){ session_destroy(); header('Location: index.php?page=login'); exit; }
if(!$userLogin && $page!=='login'){ header('Location: index.php?page=login'); exit; }

// Export CSV Riwayat
if($page==='riwayat' && ($_GET['export']??'')==='csv' && isAdmin()){
 $dari=$_GET['dari']??date('Y-m-d'); $sampai=$_GET['sampai']??date('Y-m-d'); $stmt=$pdo->prepare('SELECT * FROM transaksi WHERE DATE(tanggal) BETWEEN ? AND ? ORDER BY tanggal ASC'); $stmt->execute([$dari,$sampai]); $data=$stmt->fetchAll();
 header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="laporan-'.$dari.'-sd-'.$sampai.'.csv"'); $out=fopen('php://output','w'); fputcsv($out,['Nomor','Tanggal','Member','Metode','Subtotal','Diskon','Total','Laba']);
 foreach($data as $r){ $sl=$pdo->prepare("SELECT COALESCE(SUM((harga-harga_modal)*jumlah),0) FROM detail_transaksi WHERE transaksi_id=?"); $sl->execute([$r['id']]); fputcsv($out,[$r['nomor_transaksi'],$r['tanggal'],$r['nama_member']??'',$r['metode_bayar']??'',$r['subtotal'],$r['diskon'],$r['total_bayar'],$sl->fetchColumn()]); } fclose($out); exit;
}
// Ubah Status Pesanan Online + Masuk Omzet kalau Selesai
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='ubah_status_pesanan'){
  $id = (int)$_POST['id'];
  $statusBaru = $_POST['status']??'Baru';
  $pdo->prepare("UPDATE pesanan_online SET status=? WHERE id=?")->execute([$statusBaru, $id]);
  if($statusBaru==='Selesai'){
    $stmt = $pdo->prepare("SELECT * FROM pesanan_online WHERE id=?"); $stmt->execute([$id]); $ord = $stmt->fetch();
    if($ord){
      $cek = $pdo->prepare("SELECT COUNT(*) FROM transaksi WHERE nomor_transaksi=?"); $cek->execute([$ord['kode_pesanan']]);
      if($cek->fetchColumn()==0){
        $pdo->prepare("INSERT INTO transaksi (nomor_transaksi, tanggal, subtotal, diskon, total_bayar, uang_diterima, kembalian, metode_bayar, nama_member) VALUES (?,?,?,?,?,?,?,?,?)")->execute([$ord['kode_pesanan'], $ord['tanggal'], $ord['subtotal'], $ord['diskon'], $ord['total_bayar'], $ord['total_bayar'], 0, $ord['metode_bayar'], $ord['nama']]);
      }
    }
  }
  $_SESSION['pesan']='Status pesanan diubah.';
  redirect('pesanan_online');
}
// Member
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='tambah_member'){ $nama=trim($_POST['nama']??''); if($nama!==''){ $pdo->prepare("INSERT INTO members (nama,no_hp) VALUES (?,?)")->execute([$nama,trim($_POST['no_hp']??'')]); $_SESSION['pesan']='Member ditambahkan.'; } redirect('member'); }
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='hapus_member' && isAdmin()){ $pdo->prepare("DELETE FROM members WHERE id=?")->execute([(int)$_POST['id']]); $_SESSION['pesan']='Member dihapus.'; redirect('member'); }
// Barang
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='tambah_barang' && isAdmin()){
  $kode=trim($_POST['kode']??''); $nama=trim($_POST['nama']??''); $harga=(float)($_POST['harga']??0);
  // Upload gambar
  $namaFile = '';
  if(!empty($_FILES['gambar']['name']) && $_FILES['gambar']['error']===0){
    if(!is_dir('assets/gambar')) mkdir('assets/gambar',0777,true);
    $ext = strtolower(pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION));
    $namaFile = 'assets/gambar/'.time().'_'.preg_replace('/[^a-zA-Z0-9]/','_', $kode).'.'.$ext;
    move_uploaded_file($_FILES['gambar']['tmp_name'], $namaFile);
  }
  if($kode===''||$nama===''||$harga<=0){ $_SESSION['pesan']='Data tidak valid.'; }
  else{
    try{ $pdo->prepare('INSERT INTO barang (kode,nama,kategori,harga,harga_modal,stok,gambar) VALUES (?,?,?,?,?,?,?)')->execute([$kode,$nama,$_POST['kategori']??'Lainnya',$harga,(float)($_POST['harga_modal']??0),(int)($_POST['stok']??0),$namaFile]); $_SESSION['pesan']='Barang ditambahkan.'; }
    catch(Throwable $e){ $_SESSION['pesan']='Gagal: '.$e->getMessage(); }
  }
  redirect('barang');
}
// Void
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='void_transaksi' && isAdmin()){
 $id=(int)$_POST['id']; try{ $pdo->beginTransaction(); $d=$pdo->prepare('SELECT barang_id,jumlah FROM detail_transaksi WHERE transaksi_id=?'); $d->execute([$id]); foreach($d->fetchAll() as $x){ $pdo->prepare('UPDATE barang SET stok=stok+? WHERE id=?')->execute([(int)$x['jumlah'],(int)$x['barang_id']]); } $pdo->prepare('DELETE FROM detail_transaksi WHERE transaksi_id=?')->execute([$id]); $pdo->prepare('DELETE FROM transaksi WHERE id=?')->execute([$id]); $pdo->commit(); $_SESSION['pesan']='Transaksi dibatalkan, stok dikembalikan.'; }catch(Throwable $e){ if($pdo->inTransaction()) $pdo->rollBack(); $_SESSION['pesan']='Gagal void.'; } redirect('riwayat');
}
// Checkout
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='checkout'){
 $jumlahInput=$_POST['jumlah']??[]; $uang=(float)($_POST['uang_diterima']??0); $metode=$_POST['metode_bayar']??'Tunai'; $memberId=(int)($_POST['member_id']??0);
 try{ $pdo->beginTransaction(); $items=[]; $subtotal=0;
  foreach($jumlahInput as $id=>$j){ $id=(int)$id; $j=(int)$j; if($j<=0) continue; $s=$pdo->prepare('SELECT * FROM barang WHERE id=? FOR UPDATE'); $s->execute([$id]); $b=$s->fetch(); if(!$b) throw new RuntimeException('Barang tidak ditemukan.'); if($j>(int)$b['stok']) throw new RuntimeException('Stok '.$b['nama'].' tidak cukup.'); $nil=(float)$b['harga']*$j; $subtotal+=$nil; $items[]=['id'=>(int)$b['id'],'nama'=>$b['nama'],'harga'=>(float)$b['harga'],'modal'=>(float)($b['harga_modal']??0),'jumlah'=>$j,'subtotal'=>$nil]; }
  if(!$items) throw new RuntimeException('Pilih minimal 1 barang.');
  $diskon=$subtotal>=BATAS_DISKON?$subtotal*PERSEN_DISKON/100:0; $namaMember=''; $diskonMember=0;
  if($memberId>0){ $sm=$pdo->prepare("SELECT * FROM members WHERE id=?"); $sm->execute([$memberId]); $m=$sm->fetch(); if($m){ $namaMember=$m['nama']; $diskonMember=($subtotal-$diskon)*DISKON_MEMBER/100; } }
  $diskon+=$diskonMember; $total=$subtotal-$diskon; if($metode==='Tunai' && $uang<$total) throw new RuntimeException('Uang kurang.'); if($metode!=='Tunai') $uang=$total; $kembalian=$uang-$total; $nomor='TRX-'.date('YmdHis').'-'.random_int(100,999);
  $pdo->prepare('INSERT INTO transaksi (nomor_transaksi,subtotal,diskon,total_bayar,uang_diterima,kembalian,metode_bayar,member_id,nama_member) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$nomor,$subtotal,$diskon,$total,$uang,$kembalian,$metode,$memberId>0?$memberId:null,$namaMember]);
  $tid=(int)$pdo->lastInsertId(); $det=$pdo->prepare('INSERT INTO detail_transaksi (transaksi_id,barang_id,nama_barang,harga,harga_modal,jumlah,subtotal) VALUES (?,?,?,?,?,?,?)'); $up=$pdo->prepare('UPDATE barang SET stok=stok-? WHERE id=?');
  foreach($items as $it){ $det->execute([$tid,$it['id'],$it['nama'],$it['harga'],$it['modal'],$it['jumlah'],$it['subtotal']]); $up->execute([$it['jumlah'],$it['id']]); }
  if($memberId>0){ $pdo->prepare("UPDATE members SET poin=poin+? WHERE id=?")->execute([(int)floor($total/10000),$memberId]); }
  $pdo->commit(); $_SESSION['pesan']='Transaksi berhasil. Nomor: '.$nomor; header('Location: index.php?page=struk&id='.$tid); exit;
 }catch(Throwable $ex){ if($pdo->inTransaction()) $pdo->rollBack(); $_SESSION['pesan']=$ex instanceof RuntimeException?$ex->getMessage():'Transaksi gagal.'; redirect('transaksi'); }
}

$jumlahBarang=(int)$pdo->query('SELECT COUNT(*) FROM barang')->fetchColumn(); $totalTransaksi=(int)$pdo->query('SELECT COUNT(*) FROM transaksi')->fetchColumn();
$tanggalOmzet=$_GET['tanggal']??date('Y-m-d'); if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$tanggalOmzet)) $tanggalOmzet=date('Y-m-d');
$stmtO=$pdo->prepare('SELECT COALESCE(SUM(total_bayar),0) FROM transaksi WHERE DATE(tanggal)=?'); $stmtO->execute([$tanggalOmzet]); $omzetHariIni=(float)$stmtO->fetchColumn();
$stmtL=$pdo->prepare("SELECT COALESCE(SUM((harga-harga_modal)*jumlah),0) FROM detail_transaksi d JOIN transaksi t ON t.id=d.transaksi_id WHERE DATE(t.tanggal)=?"); $stmtL->execute([$tanggalOmzet]); $labaHariIni=(float)$stmtL->fetchColumn();
$barang=$pdo->query('SELECT * FROM barang ORDER BY nama ASC')->fetchAll(); $members=$pdo->query('SELECT * FROM members ORDER BY nama ASC')->fetchAll(); $kategoriList=['Makanan','Minuman','ATK','Snack','Lainnya'];
$filterKat=$_GET['kategori']??''; $barangTampil=$barang; if($filterKat && in_array($filterKat,$kategoriList)) $barangTampil=array_filter($barang,function($b)use($filterKat){return $b['kategori']===$filterKat;});
$stokMenipis=array_filter($barang,function($b){return (int)$b['stok']<=BATAS_STOK_MENIPIS;});
$omzet7=$pdo->query("SELECT DATE(tanggal) AS tgl, COALESCE(SUM(total_bayar),0) AS omzet FROM transaksi WHERE tanggal>=DATE_SUB(CURDATE(),INTERVAL 6 DAY) GROUP BY DATE(tanggal) ORDER BY tgl ASC")->fetchAll(); $mapOmzet=[]; foreach($omzet7 as $o)$mapOmzet[$o['tgl']]=(float)$o['omzet']; $maxOmzet=max(array_merge([1],array_values($mapOmzet)));
$editId=(int)($_GET['edit']??0); $barangEdit=null; if($page==='barang' && $editId>0){ $s=$pdo->prepare('SELECT * FROM barang WHERE id=?'); $s->execute([$editId]); $barangEdit=$s->fetch(); }
$bulanLaporan=$_GET['bulan']??date('Y-m'); $stmtLap=$pdo->prepare("SELECT COUNT(*) as jml, COALESCE(SUM(total_bayar),0) as omzet, COALESCE(SUM(subtotal),0) as sub, COALESCE(SUM(diskon),0) as disk FROM transaksi WHERE DATE_FORMAT(tanggal,'%Y-%m')=?"); $stmtLap->execute([$bulanLaporan]); $lap=$stmtLap->fetch();
$stmtLap2=$pdo->prepare("SELECT COALESCE(SUM(d.harga_modal*d.jumlah),0) as modal, COALESCE(SUM((d.harga-d.harga_modal)*d.jumlah),0) as laba FROM detail_transaksi d JOIN transaksi t ON t.id=d.transaksi_id WHERE DATE_FORMAT(t.tanggal,'%Y-%m')=?"); $stmtLap2->execute([$bulanLaporan]); $lap2=$stmtLap2->fetch();
$opnameList=$pdo->query("SELECT * FROM stok_opname ORDER BY tanggal DESC LIMIT 50")->fetchAll();
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kasir UNILAM</title><link rel="stylesheet" href="assets/style.css">
<style>
:root{--bg:#f8fafc;--card:#fff;--text:#0f172a;--muted:#64748b;--border:#e2e8f0}
body.dark{--bg:#0f172a;--card:#1e293b;--text:#f1f5f9;--muted:#94a3b8;--border:#334155}
body.dark{background:var(--bg);color:var(--text)} body.dark .panel,body.dark .stat-card,body.dark .welcome,body.dark .sidebar,body.dark .login-wrap{background:var(--card)!important;color:var(--text)} body.dark table{color:var(--text)} body.dark th{background:#334155!important;color:#fff} body.dark input,body.dark select{background:#0f172a;color:#fff;border-color:#475569!important}
.alert-danger{background:#fee2e2;border:1px solid #fca5a5;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:16px}.badge-menipis{background:#fee2e2;color:#b91c1c;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:700}.badge-aman{background:#dcfce7;color:#166534;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:700}.badge-kat{background:#e0e7ff;color:#3730a3;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:700}.badge-metode{background:#fef3c7;color:#92400e;padding:3px 8px;border-radius:20px;font-size:11px;font-weight:700}tr.stok-habis{background:#fff1f2}.chart-bars{display:flex;align-items:flex-end;gap:14px;height:160px;padding:16px 4px 0;border-bottom:1px solid #e5e7eb}.chart-col{flex:1;text-align:center}.chart-bar{background:#0b6fc2;border-radius:8px 8px 0 0;min-height:4px;margin:0 auto;width:100%;max-width:48px}.chart-label{font-size:11px;color:#666;margin-top:6px}.chart-val{font-size:11px;font-weight:700}.btn-edit{background:#f59e0b;color:#fff;border:none;padding:6px 12px;border-radius:8px;cursor:pointer;text-decoration:none;font-size:13px}.btn-void{background:#ef4444;color:#fff;border:none;padding:6px 10px;border-radius:8px;cursor:pointer;font-size:13px}.filter-row{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px}.filter-row input,.filter-row select{padding:8px;border:1px solid #ddd;border-radius:8px}.login-wrap{max-width:420px;margin:60px auto;background:#fff;padding:28px;border-radius:16px;box-shadow:0 10px 30px rgba(0,0,0,.08)}.login-wrap input{width:100%;padding:11px;border:1px solid #ddd;border-radius:10px;margin-top:6px}.login-wrap label{display:block;margin-top:12px;font-size:14px}.qr-box{display:none;background:#f8fafc;border:1px dashed #94a3b8;padding:14px;border-radius:12px;text-align:center;margin-top:10px}.pay-opt{display:flex;gap:8px;flex-wrap:wrap}.pay-opt label{background:#f1f5f9;padding:8px 14px;border-radius:20px;cursor:pointer;font-size:13px;border:1px solid #e2e8f0}.role-badge{background:#0b6fc2;color:#fff;padding:3px 10px;border-radius:20px;font-size:11px;text-transform:uppercase}.barcode-box{background:#fef9c3;border:2px dashed #eab308;padding:14px;border-radius:12px;margin-bottom:14px}.barcode-box input{width:100%;padding:12px;border:1px solid #eab308;border-radius:10px;font-size:16px}.laba-card{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff}.top-actions{display:flex;gap:8px;align-items:center}
@media print{ .sidebar,.topbar,.receipt-actions,.no-print{display:none!important} .main{margin:0!important} body{background:#fff} }
</style></head><body>
<?php if($page==='login'): ?>
<div class="login-wrap"><div style="text-align:center"><img src="assets/logo-unilam.png" style="width:72px"><h2 style="margin:8px 0 4px">Kasir UNILAM</h2><p style="color:#888;margin:0">Silakan login dulu</p></div><?php if($pesan): ?><div class="alert" style="margin-top:14px"><?=e($pesan)?></div><?php endif; ?><form method="post"><input type="hidden" name="aksi" value="login"><label>Username<input name="username" required placeholder="admin / kasir"></label><label>Password<input type="password" name="password" required placeholder="admin123 / kasir123"></label><button class="btn btn-primary btn-wide" style="margin-top:18px">Login</button></form><p style="font-size:12px;color:#888;text-align:center;margin-top:14px">Admin: admin / admin123<br>Kasir: kasir / kasir123</p></div>
<?php else: ?>
<div class="app"><aside class="sidebar"><div class="brand"><img class="brand-logo" src="assets/logo-unilam.png"><div><b>APLIKASI KASIR</b><small>Mini Project</small></div></div><div class="nav-label">MENU UTAMA</div>
<a class="<?=$page==='dashboard'?'active':''?>" href="index.php?page=dashboard">▦ <span>Dashboard</span></a>
<?php if(isAdmin()): ?><a class="<?=$page==='barang'?'active':''?>" href="index.php?page=barang">▤ <span>Data Barang</span></a><?php endif; ?>
<a class="<?=$page==='transaksi'?'active':''?>" href="index.php?page=transaksi">▣ <span>Transaksi Kasir</span></a>
<a class="<?=$page==='riwayat'?'active':''?>" href="index.php?page=riwayat">◷ <span>Riwayat Transaksi</span></a>
<?php if(isAdmin()): ?><a class="<?=$page==='member'?'active':''?>" href="index.php?page=member">▣<span>Data Member</span></a><a class="<?=$page==='opname'?'active':''?>" href="index.php?page=opname">▤<span>Stok Opname</span></a><a class="<?=$page==='laporan'?'active':''?>" href="index.php?page=laporan">▦<span>Laporan Laba Rugi</span></a><a class="<?=$page==='backup'?'active':''?>" href="index.php?page=backup">◈<span>Backup & Restore</span></a><?php endif; ?><a href="index.php?page=pesanan_online">◉<span>Pesanan Online</span></a>
<div class="sidebar-note"><b>Login sebagai:</b><p><?=e($userLogin)?> <span class="role-badge"><?=e($_SESSION['role']??'')?></span></p><a href="index.php?page=logout" style="color:#ef4444;font-weight:700">Logout →</a><br><br><b>Created by:</b><p>M.Rendi Saputra • Aji Murtayadi • Fathir Alfarizqi Glasias • Fauzi Nur</p></div></aside>
<main class="main"><header class="topbar"><div><span class="eyebrow">APLIKASI KASIR SEDERHANA</span><h1><?=ucfirst($page)?></h1></div><div class="top-actions"><button onclick="toggleDark()" class="btn btn-light no-print" id="darkBtn">🌙 Dark</button><div class="admin"><span class="avatar"><?=strtoupper(substr($userLogin,0,1))?></span><span><?=e($userLogin)?></span></div></div></header>
<?php if($pesan): ?><div class="alert"><?=e($pesan)?></div><?php endif; ?>

<?php if($page==='dashboard'): ?>
<?php if($stokMenipis && isAdmin()): ?><div class="alert-danger"><b>⚠ Stok Menipis! <?=count($stokMenipis)?> barang perlu restock</b><ul><?php foreach($stokMenipis as $sm): ?><li><?=e($sm['nama'])?> — sisa <b><?=(int)$sm['stok']?></b> — <a href="index.php?page=barang&edit=<?=(int)$sm['id']?>">Tambah stok →</a></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="welcome"><div><span class="eyebrow light">SELAMAT DATANG, <?=strtoupper(e($userLogin))?></span><h2>Kelola transaksi lebih mudah.</h2><p>Sistem kasir sederhana untuk mencatat penjualan dan menghitung pembayaran secara otomatis.</p><a class="btn btn-yellow" href="index.php?page=transaksi">+ Buat Transaksi</a></div><div class="welcome-art">🛍️</div></section>
<section class="stats"><div class="stat-card"><span class="stat-icon purple">▤</span><div><small>Total Barang</small><strong><?=$jumlahBarang?></strong><small><?=count($members)?> member</small></div></div><div class="stat-card"><span class="stat-icon orange">▣</span><div><small>Total Transaksi</small><strong><?=$totalTransaksi?></strong><small>Seluruh transaksi</small></div></div><div class="stat-card"><span class="stat-icon green">Rp</span><div><small>Omzet Hari Ini</small><strong class="money"><?=rupiah($omzetHariIni)?></strong><small>Keuntungan: <b style="color:#16a34a"><?=rupiah($labaHariIni)?></b></small><form method="GET"><input type="hidden" name="page" value="dashboard"><input type="date" name="tanggal" value="<?=e($tanggalOmzet)?>"><button type="submit" style="padding:6px 12px;border:none;border-radius:8px;background:#0b6fc2;color:#fff;font-weight:600;cursor:pointer;margin-top:6px">Lihat</button></form></div></div></section>
<section class="panel"><div class="panel-heading"><div><h3>Grafik Omzet 7 Hari Terakhir</h3><p>Omzet per hari</p></div></div><div class="chart-bars"><?php for($i=6;$i>=0;$i--): $tgl=date('Y-m-d',strtotime("-$i days")); $val=$mapOmzet[$tgl]??0; $tinggi=$maxOmzet>0?max(4,($val/$maxOmzet)*130):4; ?><div class="chart-col"><div class="chart-val"><?=rupiah($val)?></div><div class="chart-bar" style="height:<?=$tinggi?>px"></div><div class="chart-label"><?=date('d/m',strtotime($tgl))?><br><?=date('D',strtotime($tgl))?></div></div><?php endfor; ?></div></section>
<section class="panel"><div class="panel-heading"><div><h3>Barang Tersedia</h3><p>6 barang pertama</p></div><a class="text-link" href="index.php?page=barang">Kelola barang →</a></div><div class="table-wrap"><table><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Jual</th><th>Modal</th><th>Stok</th><th>Status</th></tr></thead><tbody><?php foreach(array_slice($barang,0,6) as $b): ?><tr class="<?=(int)$b['stok']<=BATAS_STOK_MENIPIS?'stok-habis':''?>"><td><span class="code"><?=e($b['kode'])?></span></td><td><b><?=e($b['nama'])?></b></td><td><span class="badge-kat"><?=e($b['kategori']??'Lainnya')?></span></td><td><?=rupiah($b['harga'])?></td><td><?=rupiah($b['harga_modal']??0)?></td><td><?=(int)$b['stok']?></td><td><?=(int)$b['stok']<=BATAS_STOK_MENIPIS?'<span class="badge-menipis">MENIPIS</span>':'<span class="badge-aman">AMAN</span>'?></td></tr><?php endforeach; ?></tbody></table></div></section>

<?php elseif($page==='barang'): ?>
<?php if(!isAdmin()): ?><section class="panel">Hanya Admin yang bisa kelola barang.</section><?php else: ?>
<section class="panel"><div class="panel-heading"><div><h3><?=$barangEdit?'Edit Barang':'Tambah Barang'?></h3><p>Harga Modal dipakai buat hitung laba</p></div></div><form method="post" enctype="multipart/form-data" class="form-grid"><input type="hidden" name="aksi" value="<?=$barangEdit?'edit_barang':'tambah_barang'?>"><?php if($barangEdit): ?><input type="hidden" name="id" value="<?=(int)$barangEdit['id']?>"><?php endif; ?><label>Kode Barang (bisa dipakai Barcode)<input name="kode" required value="<?=$barangEdit?e($barangEdit['kode']):''?>" placeholder="BRG006"></label><label>Nama Barang<input name="nama" required value="<?=$barangEdit?e($barangEdit['nama']):''?>"></label><label>Kategori<select name="kategori"><?php foreach($kategoriList as $k): ?><option value="<?=$k?>" <?=($barangEdit && $barangEdit['kategori']===$k)?'selected':''?>><?=$k?></option><?php endforeach; ?></select></label><label>Harga Jual (Rp)<input type="number" name="harga" required min="1" value="<?=$barangEdit?e($barangEdit['harga']):''?>"></label><label>Harga Modal (Rp)<input type="number" name="harga_modal" min="0" value="<?=$barangEdit?e($barangEdit['harga_modal']??0):''?>"></label><label>Stok<input type="number" name="stok" required min="0" value="<?=$barangEdit?e($barangEdit['stok']):''?>"></label><label style="grid-column:1/-1">Gambar Barang (opsional)<input type="file" name="gambar" accept="image/*" style="padding:8px;background:#fff"></label><div class="form-actions"><button class="btn btn-primary"><?=$barangEdit?'Simpan Perubahan':'Simpan Barang'?></button><?php if($barangEdit): ?><a class="btn btn-light" href="index.php?page=barang">Batal</a><?php endif; ?></div></form></section>
<section class="panel"><div class="panel-heading"><div><h3>Daftar Barang</h3><p><?=count($barang)?> barang • <?=count($stokMenipis)?> menipis</p></div></div><form method="GET" class="filter-row"><input type="hidden" name="page" value="barang"><label>Filter Kategori<select name="kategori"><option value="">Semua</option><?php foreach($kategoriList as $k): ?><option value="<?=$k?>" <?=$filterKat===$k?'selected':''?>><?=$k?></option><?php endforeach; ?></select></label><button class="btn btn-primary">Filter</button><a class="btn btn-light" href="index.php?page=barang">Reset</a></form><div class="table-wrap"><table><thead><tr><th>Gambar</th><th>Kode / Barcode</th><th>Nama</th><th>Kategori</th><th>Jual</th><th>Modal</th><th>Laba/item</th><th>Stok</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach($barangTampil as $b): $li=(float)$b['harga']-(float)($b['harga_modal']??0); ?><tr class="<?=(int)$b['stok']<=BATAS_STOK_MENIPIS?'stok-habis':''?>"><td><?php if(!empty($b['gambar'])): ?><img src="<?=e($b['gambar'])?>" style="width:50px;height:50px;object-fit:cover;border-radius:8px"><?php else: ?>—<?php endif; ?></td><td><span class="code"><?=e($b['kode'])?></span></td><td><b><?=e($b['nama'])?></b></td><td><span class="badge-kat"><?=e($b['kategori']??'Lainnya')?></span></td><td><?=rupiah($b['harga'])?></td><td><?=rupiah($b['harga_modal']??0)?></td><td style="color:#16a34a;font-weight:700"><?=rupiah($li)?></td><td><?=(int)$b['stok']?></td><td><?=(int)$b['stok']<=BATAS_STOK_MENIPIS?'<span class="badge-menipis">MENIPIS</span>':'<span class="badge-aman">AMAN</span>'?></td><td style="display:flex;gap:6px"><a class="btn-edit" href="index.php?page=barang&edit=<?=(int)$b['id']?>">Edit</a><form method="post" onsubmit="return confirm('Hapus barang ini?')"><input type="hidden" name="aksi" value="hapus_barang"><input type="hidden" name="id" value="<?=(int)$b['id']?>"><button class="btn-delete">Hapus</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>

<?php elseif($page==='member'): ?>
<?php if(!isAdmin()): ?><section class="panel">Hanya Admin.</section><?php else: ?>
<section class="panel"><div class="panel-heading"><div><h3>Tambah Member</h3><p>Member diskon 5% + poin 1 per Rp 10.000</p></div></div><form method="post"><input type="hidden" name="aksi" value="tambah_member"><label>Nama Member<input name="nama" required></label><label>No. HP<input name="no_hp"></label><div class="form-actions"><button class="btn btn-primary">Simpan Member</button></div></form></section>
<section class="panel"><div class="panel-heading"><div><h3>Daftar Member</h3><p><?=count($members)?> member</p></div></div><div class="table-wrap"><table><thead><tr><th>Nama</th><th>No. HP</th><th>Poin</th><th>Aksi</th></tr></thead><tbody><?php foreach($members as $m): ?><tr><td><b><?=e($m['nama'])?></b></td><td><?=e($m['no_hp'])?></td><td><b style="color:#f59e0b"><?=(int)$m['poin']?> poin</b></td><td><form method="post" onsubmit="return confirm('Hapus member?')"><input type="hidden" name="aksi" value="hapus_member"><input type="hidden" name="id" value="<?=(int)$m['id']?>"><button class="btn-delete">Hapus</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>

<?php elseif($page==='transaksi'): ?>
<div class="no-print" style="display:flex;justify-content:space-between;gap:10px;margin-bottom:12px;flex-wrap:wrap"><h2 style="margin:0">Transaksi Kasir</h2><button class="btn btn-light" onclick="toggleFullscreen()">⛶ Fullscreen Kasir</button></div>
<form method="post" class="panel" id="formTransaksi"><input type="hidden" name="aksi" value="checkout">
<div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap"><div><p style="color:#888;margin:0">Member dapat diskon tambahan 5%</p></div><div style="min-width:260px"><input type="text" id="cariBarang" placeholder="🔍 Cari kode / nama barang..." style="width:100%;padding:10px 14px;border:1px solid #ddd;border-radius:10px"></div></div>
<div class="filter-row"><label>Member<select name="member_id" id="memberSelect"><option value="0">Tanpa Member</option><?php foreach($members as $m): ?><option value="<?=(int)$m['id']?>"><?=e($m['nama'])?> - <?=(int)$m['poin']?> poin</option><?php endforeach; ?></select></label><label>Filter Kategori<select id="filterKategori"><option value="">Semua Kategori</option><?php foreach($kategoriList as $k): ?><option value="<?=$k?>"><?=$k?></option><?php endforeach; ?></select></label></div>
<div class="table-wrap"><table><thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Harga</th><th>Stok</th><th style="width:130px">Jumlah</th></tr></thead><tbody><?php foreach($barang as $b): ?><tr data-kat="<?=e($b['kategori']??'Lainnya')?>" data-kode="<?=strtoupper(e($b['kode']))?>"><td><span class="code"><?=e($b['kode'])?></span></td><td><b><?=e($b['nama'])?></b><?=(int)$b['stok']<=BATAS_STOK_MENIPIS?' <span class="badge-menipis">MENIPIS</span>':''?></td><td><span class="badge-kat"><?=e($b['kategori']??'Lainnya')?></span></td><td><?=rupiah($b['harga'])?></td><td><?=(int)$b['stok']?></td><td><input class="qty" type="number" name="jumlah[<?=(int)$b['id']?>]" min="0" max="<?=(int)$b['stok']?>" value="0" data-harga="<?=e($b['harga'])?>" <?=(int)$b['stok']===0?'disabled':''?>></td></tr><?php endforeach; ?></tbody></table></div>
<div class="checkout-grid"><div class="payment-box"><h3>Pembayaran</h3><label>Metode Bayar</label><div class="pay-opt"><label><input type="radio" name="metode_bayar" value="Tunai" checked> <span>💵 Tunai</span></label><label><input type="radio" name="metode_bayar" value="QRIS"> <span>📱 QRIS</span></label><label><input type="radio" name="metode_bayar" value="Transfer"> <span>🏦 Transfer</span></label></div><div class="qr-box" id="qrBox"><div style="font-size:48px">📱</div><b>Scan QRIS Kasir UNILAM</b><p style="margin:4px 0;color:#666;font-size:13px">Tunjukkan QR ini ke pembeli.</p><div style="background:#fff;border:2px solid #000;display:inline-block;padding:12px;font-family:monospace;font-size:12px">QRIS<br>UNILAM<br>*** 1234 ***</div></div><div class="calc-row"><span>Subtotal</span><b id="subtotalPreview">Rp 0</b></div><div class="calc-row"><span>Diskon (10% jika ≥ Rp100.000)</span><b id="diskonPreview">Rp 0</b></div><div class="calc-row"><span>Diskon Member (5%)</span><b id="diskonMemberPreview">Rp 0</b></div><div class="calc-row total-row"><span>Total Bayar</span><strong id="totalPreview">Rp 0</strong></div><div id="tunaiBox"><label>Uang Diterima (Rp)<input type="number" name="uang_diterima" id="uang" min="0" step="1" placeholder="Masukkan uang"></label><div class="calc-row"><span>Perkiraan Kembalian</span><b id="kembalianPreview">Rp 0</b></div></div><button class="btn btn-primary btn-wide">Proses Pembayaran</button></div></div></form>

<?php elseif($page==='riwayat'): ?>
<?php $dari=$_GET['dari']??''; $sampai=$_GET['sampai']??''; $where=''; $params=[]; if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$dari)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$sampai)){ $where='WHERE DATE(tanggal) BETWEEN ? AND ?'; $params=[$dari,$sampai]; } $stmtR=$pdo->prepare("SELECT * FROM transaksi $where ORDER BY tanggal DESC LIMIT 100"); $stmtR->execute($params); $riwayat=$stmtR->fetchAll(); $totalFilter=0; $labaFilter=0; foreach($riwayat as $x){ $totalFilter+=(float)$x['total_bayar']; $sl=$pdo->prepare("SELECT COALESCE(SUM((harga-harga_modal)*jumlah),0) FROM detail_transaksi WHERE transaksi_id=?"); $sl->execute([$x['id']]); $labaFilter+=(float)$sl->fetchColumn(); } ?>
<section class="panel"><div class="panel-heading"><div><h3>Riwayat Penjualan</h3><p><?=$dari&&$sampai?"Filter: $dari s/d $sampai • Omzet: ".rupiah($totalFilter)." • Laba: ".rupiah($labaFilter):'100 transaksi terbaru'?></p></div></div><form method="GET" class="filter-row"><input type="hidden" name="page" value="riwayat"><label>Dari<input type="date" name="dari" value="<?=e($dari?:date('Y-m-d'))?>"></label><label>Sampai<input type="date" name="sampai" value="<?=e($sampai?:date('Y-m-d'))?>"></label><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-light" href="index.php?page=riwayat">Reset</a><?php if(isAdmin()): ?><a class="btn btn-yellow" href="index.php?page=riwayat&export=csv&dari=<?=e($dari?:date('Y-m-d'))?>&sampai=<?=e($sampai?:date('Y-m-d'))?>">⬇ Export Excel (CSV)</a><?php endif; ?></form><div class="table-wrap"><table><thead><tr><th>No. Transaksi</th><th>Tanggal</th><th>Member</th><th>Metode</th><th>Subtotal</th><th>Diskon</th><th>Total</th><th>Detail</th><?php if(isAdmin()): ?><th>Aksi</th><?php endif; ?></tr></thead><tbody><?php foreach($riwayat as $r): ?><tr><td><span class="code"><?=e($r['nomor_transaksi'])?></span></td><td><?=e(date('d/m/Y H:i',strtotime($r['tanggal'])))?></td><td><?=e($r['nama_member']??'-')?></td><td><span class="badge-metode"><?=e($r['metode_bayar']??'Tunai')?></span></td><td><?=rupiah($r['subtotal'])?></td><td><?=rupiah($r['diskon'])?></td><td><b><?=rupiah($r['total_bayar'])?></b></td><td><a class="text-link" href="index.php?page=struk&id=<?=(int)$r['id']?>">Lihat struk</a></td><?php if(isAdmin()): ?><td><form method="post" onsubmit="return confirm('Batalkan transaksi ini? Stok akan dikembalikan.')"><input type="hidden" name="aksi" value="void_transaksi"><input type="hidden" name="id" value="<?=(int)$r['id']?>"><button class="btn-void">Void</button></form></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div></section>

<?php elseif($page==='opname'): ?>
<?php if(!isAdmin()): ?><section class="panel">Hanya Admin.</section><?php else: ?>
<section class="panel"><div class="panel-heading"><div><h3>Stok Opname</h3><p>Hitung stok asli di toko, bandingkan dengan sistem</p></div></div><form method="post" class="form-grid"><input type="hidden" name="aksi" value="opname"><label>Pilih Barang<select name="barang_id" required><?php foreach($barang as $b): ?><option value="<?=(int)$b['id']?>"><?=e($b['nama'])?> - Sistem: <?=(int)$b['stok']?></option><?php endforeach; ?></select></label><label>Stok Fisik (hasil hitung)<input type="number" name="stok_fisik" required min="0" placeholder="Contoh: 18"></label><label>Keterangan<input name="keterangan" placeholder="Contoh: Ada yang rusak 2"></label><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="sesuaikan" value="1" checked> Langsung sesuaikan stok di sistem?</label><div class="form-actions"><button class="btn btn-primary">Simpan Opname</button></div></form></section>
<section class="panel"><div class="panel-heading"><div><h3>Riwayat Opname</h3><p>50 terakhir</p></div></div><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Barang</th><th>Sistem</th><th>Fisik</th><th>Selisih</th><th>Keterangan</th></tr></thead><tbody><?php foreach($opnameList as $o): ?><tr><td><?=e(date('d/m/Y H:i',strtotime($o['tanggal'])))?></td><td><b><?=e($o['nama_barang'])?></b></td><td><?=(int)$o['stok_sistem']?></td><td><?=(int)$o['stok_fisik']?></td><td style="font-weight:700;color:<?=(int)$o['selisih']===0?'#16a34a':((int)$o['selisih']<0?'#dc2626':'#f59e0b')?>"><?=(int)$o['selisih']>0?'+':''?><?=(int)$o['selisih']?></td><td><?=e($o['keterangan'])?></td></tr><?php endforeach; ?><?php if(!$opnameList): ?><tr><td colspan="6" class="empty">Belum ada opname.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php elseif($page==='laporan'): ?>
<?php if(!isAdmin()): ?><section class="panel">Hanya Admin.</section><?php else: ?>
<section class="panel"><div class="panel-heading"><div><h3>Laporan Laba Rugi Bulanan</h3><p>Bulan: <?=e($bulanLaporan)?></p></div></div><form method="GET" class="filter-row no-print"><input type="hidden" name="page" value="laporan"><label>Pilih Bulan<input type="month" name="bulan" value="<?=e($bulanLaporan)?>"></label><button class="btn btn-primary">Lihat Laporan</button><button class="btn btn-yellow" type="button" onclick="window.print()">🖨 Print Laporan</button></form>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:14px"><div class="stat-card"><div><small>Total Transaksi</small><strong><?=(int)($lap['jml']??0)?></strong></div></div><div class="stat-card"><div><small>Omzet (Total Jual)</small><strong><?=rupiah($lap['omzet']??0)?></strong></div></div><div class="stat-card"><div><small>Total Modal</small><strong><?=rupiah($lap2['modal']??0)?></strong></div></div><div class="stat-card laba-card"><div><small style="color:#fff">LABA BERSIH</small><strong><?=rupiah($lap2['laba']??0)?></strong><small style="color:#dcfce7">Omzet - Modal - Diskon</small></div></div></div>
<div class="table-wrap"><table><thead><tr><th>Keterangan</th><th>Jumlah</th></tr></thead><tbody><tr><td>Penjualan Kotor (Subtotal)</td><td><?=rupiah($lap['sub']??0)?></td></tr><tr><td>Diskon Diberikan</td><td>- <?=rupiah($lap['disk']??0)?></td></tr><tr><td><b>Omzet Bersih</b></td><td><b><?=rupiah($lap['omzet']??0)?></b></td></tr><tr><td>Total Harga Modal</td><td>- <?=rupiah($lap2['modal']??0)?></td></tr><tr><td style="background:#dcfce7"><b>LABA BERSIH</b></td><td style="background:#dcfce7"><b><?=rupiah($lap2['laba']??0)?></b></td></tr></tbody></table></div>
<p style="font-size:12px;color:#888">Rumus: Laba = (Harga Jual - Harga Modal) x Jumlah Terjual. Diskon sudah mengurangi omzet.</p></section>
<?php endif; ?>

<?php elseif($page==='backup'): ?>
<?php if(!isAdmin()): ?><section class="panel">Hanya Admin.</section><?php else: ?>
<section class="panel"><div class="panel-heading"><div><h3>Backup & Restore</h3><p>Amankan data sebelum demo / sidang</p></div></div><p>Total data sekarang: <?=count($barang)?> barang, <?=$totalTransaksi?> transaksi, <?=count($members)?> member</p><div style="display:flex;gap:10px;flex-wrap:wrap"><a class="btn btn-primary" href="index.php?page=backup&aksi=download">⬇ Download Backup (JSON)</a></div><hr><h4>Restore Data</h4><form method="post" enctype="multipart/form-data" onsubmit="return confirm('Restore akan menimpa data barang & transaksi sekarang. Lanjut?')"><input type="hidden" name="aksi" value="restore"><input type="file" name="file_backup" accept=".json" required><button class="btn btn-yellow" style="margin-top:10px">Upload & Restore</button></form><p style="font-size:12px;color:#888">Tips: Download backup dulu sebelum restore, biar aman.</p></section>
<?php endif; ?>
<?php elseif($page==='pesanan_online'): ?>
<?php $pesanan=$pdo->query("SELECT * FROM pesanan_online ORDER BY tanggal DESC LIMIT 100")->fetchAll(); ?>
<section class="panel"><div class="panel-heading"><div><h3>Pesanan Online Masuk</h3><p><?=count($pesanan)?> pesanan</p></div></div><div class="table-wrap"><table><thead><tr><th>Kode</th><th>Pembeli</th><th>Alamat</th><th>Isi Pesanan</th><th>Total</th><th>Metode</th><th>Status</th></tr></thead><tbody>
<?php foreach($pesanan as $p): ?><tr><td><span class="code"><?=e($p['kode_pesanan'])?></span><br><small><?=e(date('d/m/Y H:i',strtotime($p['tanggal'])))?></small></td><td><b><?=e($p['nama'])?></b><br><?=e($p['no_hp'])?></td><td><?=e($p['alamat'])?><br><small><?=e($p['catatan'])?></small></td><td style="white-space:pre-line"><?=e($p['items'])?></td><td><b><?=rupiah($p['total_bayar'])?></b></td><td><?=e($p['metode_bayar'])?></td><td>
  <form method="post" style="margin:0">
    <input type="hidden" name="aksi" value="ubah_status_pesanan">
    <input type="hidden" name="id" value="<?=$p['id']?>">
    <select name="status" onchange="this.form.submit()" style="padding:7px 8px;border-radius:8px;border:1px solid #dbeafe;font-weight:700;color:#0B4F8A;cursor:pointer">
      <option value="Baru" <?=$p['status']==='Baru'?'selected':''?>>Baru</option>
      <option value="Diproses" <?=$p['status']==='Diproses'?'selected':''?>>Diproses</option>
      <option value="Selesai" <?=$p['status']==='Selesai'?'selected':''?>>Selesai</option>
      <option value="Batal" <?=$p['status']==='Batal'?'selected':''?>>Batal</option>
    </select>
  </form>
</td></tr><?php endforeach; ?>
<?php if(!$pesanan): ?><tr><td colspan="7" class="empty">Belum ada pesanan online.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php elseif($page==='struk'): ?>
<?php $id=(int)($_GET['id']??0); $stmt=$pdo->prepare('SELECT * FROM transaksi WHERE id=?'); $stmt->execute([$id]); $trx=$stmt->fetch(); $details=[]; if($trx){ $stmt=$pdo->prepare('SELECT * FROM detail_transaksi WHERE transaksi_id=?'); $stmt->execute([$id]); $details=$stmt->fetchAll(); } ?>
<?php if($trx): ?><section class="receipt"><div class="receipt-head"><img class="receipt-logo" src="assets/logo-unilam.png"><h2>Kasir UNILAM</h2><p>Bukti Pembayaran</p><span class="code"><?=e($trx['nomor_transaksi'])?></span><small><?=e(date('d/m/Y H:i',strtotime($trx['tanggal'])))?></small><br><small>Kasir: <?=e($userLogin)?> • Metode: <?=e($trx['metode_bayar']??'Tunai')?><?php if(!empty($trx['nama_member'])): ?> • Member: <?=e($trx['nama_member'])?><?php endif; ?></small></div><div class="table-wrap"><table><thead><tr><th>Barang</th><th>Qty</th><th>Subtotal</th></tr></thead><tbody><?php foreach($details as $d): ?><tr><td><?=e($d['nama_barang'])?><small class="block-muted"><?=rupiah($d['harga'])?> / item</small></td><td><?=(int)$d['jumlah']?></td><td><?=rupiah($d['subtotal'])?></td></tr><?php endforeach; ?></tbody></table></div><div class="receipt-totals"><div><span>Subtotal</span><b><?=rupiah($trx['subtotal'])?></b></div><div><span>Diskon</span><b><?=rupiah($trx['diskon'])?></b></div><div class="grand"><span>Total Bayar</span><b><?=rupiah($trx['total_bayar'])?></b></div><div><span>Uang Diterima</span><b><?=rupiah($trx['uang_diterima'])?></b></div><div><span>Kembalian</span><b><?=rupiah($trx['kembalian'])?></b></div></div><p class="thanks">Terima kasih telah berbelanja!</p><div class="receipt-actions"><button class="btn btn-primary" onclick="window.print()">Cetak Struk</button><a class="btn btn-light" href="index.php?page=transaksi">Transaksi Baru</a></div></section><?php else: ?><section class="panel">Data transaksi tidak ditemukan.</section><?php endif; ?>
<?php else: ?><section class="panel"><h3>Halaman tidak ditemukan</h3><a class="text-link" href="index.php">Kembali ke dashboard</a></section><?php endif; ?>
<footer>© <?=date('Y')?> Kasir UNILAM · Projek Mini Algoritma dan Pemrograman</footer></main></div>
<?php endif; ?>
<script>
function toggleDark(){ document.body.classList.toggle('dark'); localStorage.setItem('dark', document.body.classList.contains('dark')?'1':'0'); document.getElementById('darkBtn').textContent=document.body.classList.contains('dark')?'☀️ Light':'🌙 Dark'; }
if(localStorage.getItem('dark')==='1'){ document.body.classList.add('dark'); }
function toggleFullscreen(){ if(!document.fullscreenElement) document.documentElement.requestFullscreen(); else document.exitFullscreen(); }
const qtyInputs=document.querySelectorAll('.qty'); const uangInput=document.getElementById('uang'); const rupiahJS=n=>'Rp '+Math.round(n).toLocaleString('id-ID');
function hitungPreview(){ if(!qtyInputs.length) return; let subtotal=0; qtyInputs.forEach(i=>{ subtotal+=Number(i.dataset.harga)*Math.max(0,parseInt(i.value||'0',10)); }); let diskon=subtotal>=100000?subtotal*0.10:0; let isMember=document.getElementById('memberSelect') && document.getElementById('memberSelect').value!=='0'; let diskonMember=isMember?(subtotal-diskon)*0.05:0; let total=subtotal-diskon-diskonMember; let uang=Number(uangInput?.value||0); const el=id=>document.getElementById(id); if(el('subtotalPreview'))el('subtotalPreview').textContent=rupiahJS(subtotal); if(el('diskonPreview'))el('diskonPreview').textContent=rupiahJS(diskon); if(el('diskonMemberPreview'))el('diskonMemberPreview').textContent=rupiahJS(diskonMember); if(el('totalPreview'))el('totalPreview').textContent=rupiahJS(total); if(el('kembalianPreview'))el('kembalianPreview').textContent=rupiahJS(Math.max(0,uang-total)); }
qtyInputs.forEach(i=>i.addEventListener('input',hitungPreview)); uangInput?.addEventListener('input',hitungPreview); document.getElementById('memberSelect')?.addEventListener('change',hitungPreview);
document.querySelectorAll('input[name="metode_bayar"]').forEach(r=>r.addEventListener('change',function(){ let isTunai=this.value==='Tunai'; document.getElementById('tunaiBox').style.display=isTunai?'':'none'; document.getElementById('qrBox').style.display=this.value==='QRIS'?'block':'none'; if(!isTunai && uangInput) uangInput.removeAttribute('required'); if(isTunai && uangInput) uangInput.setAttribute('required',''); }));
document.getElementById('cariBarang')?.addEventListener('input',function(){ let k=this.value.toLowerCase(); document.querySelectorAll('#formTransaksi tbody tr').forEach(row=>{ row.style.display=row.innerText.toLowerCase().includes(k)?'':'none'; }); });
document.getElementById('filterKategori')?.addEventListener('change',function(){ let k=this.value; document.querySelectorAll('#formTransaksi tbody tr').forEach(row=>{ row.style.display=!k||row.dataset.kat===k?'':'none'; }); });
document.getElementById('barcodeInput')?.addEventListener('keydown',function(e){ if(e.key!=='Enter') return; e.preventDefault(); let kode=this.value.trim().toUpperCase(); if(!kode) return; let ketemu=false; document.querySelectorAll('#formTransaksi tbody tr').forEach(row=>{ if(row.dataset.kode===kode){ let inp=row.querySelector('.qty'); inp.value=parseInt(inp.value||'0',10)+1; inp.dispatchEvent(new Event('input')); row.style.background='#fef9c3'; setTimeout(()=>row.style.background='',800); document.getElementById('barcodeInfo').textContent='✅ '+row.querySelector('td:nth-child(2)').innerText+' ditambahkan! Scan lagi untuk +1'; ketemu=true; } }); if(!ketemu) document.getElementById('barcodeInfo').textContent='❌ Kode '+kode+' tidak ditemukan. Cek Data Barang.'; this.value=''; this.focus(); });
hitungPreview();
</script></body></html>