<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

$host     = 'sql208.infinityfree.com';
$dbname   = 'if0_41895414_spring';
$username = 'if0_41895414';
$password = 'JNSRUzYL0X';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));
}

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch($action) {
        case 'login':                if ($method==='POST') handleLogin($pdo); break;
        case 'getBranches':          if ($method==='GET')  getBranches($pdo); break;
        case 'createBranch':         if ($method==='POST') createBranch($pdo); break;
        case 'getBranchStock':       if ($method==='GET')  getBranchStock($pdo); break;
        case 'getDealers':           if ($method==='GET')  getDealers($pdo); break;
        case 'createDealer':         if ($method==='POST') createDealer($pdo); break;
        case 'getProducts':          if ($method==='GET')  getProducts($pdo); break;
        case 'createProduct':        if ($method==='POST') createProduct($pdo); break;
        case 'updateProductPrices':  if ($method==='POST') updateProductPrices($pdo); break;
        case 'createPurchase':       if ($method==='POST') createPurchase($pdo); break;
        case 'getPurchases':         if ($method==='GET')  getPurchases($pdo); break;
        case 'transferStock':        if ($method==='POST') transferStock($pdo); break;
        case 'getStockTransfers':    if ($method==='GET')  getStockTransfers($pdo); break;
        case 'getCustomers':         if ($method==='GET')  getCustomers($pdo); break;
        case 'createCustomer':       if ($method==='POST') createCustomer($pdo); break;
        case 'updateCreditLimit':    if ($method==='POST') updateCreditLimit($pdo); break;
        // ---- NEW ----
        case 'updateCustomerDiscount':  if ($method==='POST') updateCustomerDiscount($pdo); break;
        case 'updateCustomerSettings':  if ($method==='POST') updateCustomerSettings($pdo); break;
        // -------------
        case 'createInvoice':        if ($method==='POST') createInvoice($pdo); break;
        case 'getInvoices':          if ($method==='GET')  getInvoices($pdo); break;
        case 'getDashboardStats':    if ($method==='GET')  getDashboardStats($pdo); break;
        case 'getProfitReport':      if ($method==='GET')  getProfitReport($pdo); break;
        case 'getCategories':        if ($method==='GET')  getCategories($pdo); break;
        case 'getBrands':            if ($method==='GET')  getBrands($pdo); break;
        default: echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

// ==================== AUTH ====================
function handleLogin($pdo) {
    $data     = json_decode(file_get_contents('php://input'), true);
    $username = $data['username'] ?? '';
    $password = md5($data['password'] ?? '');

    $stmt = $pdo->prepare("SELECT * FROM branches WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $branch = $stmt->fetch();
    if ($branch) {
        echo json_encode(['success' => true, 'user' => [
            'id'          => $branch['id'],
            'name'        => $branch['manager_name'],
            'username'    => $branch['username'],
            'role'        => 'manager',
            'branch'      => $branch['branch_name'],
            'branch_code' => $branch['branch_code'],
            'branch_type' => $branch['branch_type']
        ]]);
        return;
    }

    $stmt = $pdo->prepare("SELECT id, username, full_name, role FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$username, $password]);
    $user = $stmt->fetch();
    if ($user) {
        echo json_encode(['success' => true, 'user' => [
            'id'       => $user['id'],
            'name'     => $user['full_name'],
            'username' => $user['username'],
            'role'     => $user['role'],
            'branch'   => 'Main Branch',
            'branch_type' => 'main'
        ]]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
    }
}

// ==================== BRANCHES ====================
function getBranches($pdo) {
    $stmt = $pdo->query("SELECT * FROM branches ORDER BY branch_type DESC, branch_name");
    $branches = $stmt->fetchAll();
    foreach ($branches as &$b) unset($b['password']);
    echo json_encode(['success' => true, 'data' => $branches]);
}

function createBranch($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $code   = $data['branch_code'] ?? ('BR' . date('Ymd') . rand(100,999));
        $hashed = md5($data['password']);
        $stmt   = $pdo->prepare("INSERT INTO branches (branch_code,branch_name,location,manager_name,username,password,phone,email,created_by) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$code,$data['branch_name'],$data['location']??'',$data['manager_name']??'',$data['username'],$hashed,$data['phone']??'',$data['email']??'',$data['created_by']??1]);
        $bid = $pdo->lastInsertId();
        $stmt = $pdo->query("SELECT id FROM products");
        foreach ($stmt->fetchAll() as $p) {
            $pdo->prepare("INSERT INTO branch_stock (branch_id,product_id,quantity) VALUES (?,?,0) ON DUPLICATE KEY UPDATE quantity=quantity")->execute([$bid,$p['id']]);
        }
        echo json_encode(['success'=>true,'message'=>'Branch created successfully','branch'=>['id'=>$bid,'code'=>$code,'username'=>$data['username'],'password'=>$data['password']]]);
    } catch(Exception $e) { echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function getBranchStock($pdo) {
    $bid = $_GET['branch_id'] ?? 0;
    $stmt = $pdo->prepare("SELECT p.id,p.name,p.selling_price,bs.quantity FROM branch_stock bs JOIN products p ON bs.product_id=p.id WHERE bs.branch_id=? ORDER BY p.name");
    $stmt->execute([$bid]);
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

// ==================== DEALERS ====================
function getDealers($pdo) {
    $stmt = $pdo->query("SELECT * FROM dealers ORDER BY name");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

function createDealer($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $code = 'DLR'.date('Ymd').rand(100,999);
        $stmt = $pdo->prepare("INSERT INTO dealers (dealer_code,name,contact_person,phone,email,address,discount_percentage,created_by) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$code,$data['name'],$data['contact_person']??'',$data['phone']??'',$data['email']??'',$data['address']??'',$data['discount_percentage']??0,$data['created_by']??1]);
        echo json_encode(['success'=>true,'message'=>'Dealer created successfully','dealer_code'=>$code]);
    } catch(Exception $e) { echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

// ==================== PRODUCTS ====================
function getProducts($pdo) {
    $stmt = $pdo->query("SELECT p.*,c.name as category_name,b.name as brand_name FROM products p LEFT JOIN categories c ON p.category_id=c.id LEFT JOIN brands b ON p.brand_id=b.id ORDER BY p.id DESC");
    $products = $stmt->fetchAll();
    foreach ($products as &$p) {
        $s = $pdo->prepare("SELECT COALESCE(SUM(bs.quantity),0) as total_stock FROM branch_stock bs JOIN branches br ON bs.branch_id=br.id WHERE bs.product_id=? AND br.branch_type='main'");
        $s->execute([$p['id']]);
        $p['current_stock'] = $s->fetch()['total_stock'];
    }
    echo json_encode(['success'=>true,'data'=>$products]);
}

function createProduct($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO products (name,category_id,brand_id,purchase_price,selling_price,created_by) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$data['name'],$data['category_id']??null,$data['brand_id']??null,$data['purchase_price'],$data['selling_price'],$data['created_by']??1]);
        $pid = $pdo->lastInsertId();
        foreach ($pdo->query("SELECT id FROM branches")->fetchAll() as $b) {
            $pdo->prepare("INSERT INTO branch_stock (branch_id,product_id,quantity) VALUES (?,?,0)")->execute([$b['id'],$pid]);
        }
        $pdo->commit();
        echo json_encode(['success'=>true,'message'=>'Product created successfully','product_id'=>$pid]);
    } catch(Exception $e) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function updateProductPrices($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    $stmt = $pdo->prepare("UPDATE products SET purchase_price=?,selling_price=? WHERE id=?");
    if ($stmt->execute([$data['purchase_price'],$data['selling_price'],$data['product_id']]))
        echo json_encode(['success'=>true,'message'=>'Prices updated']);
    else
        echo json_encode(['success'=>false,'message'=>'Failed to update']);
}

// ==================== PURCHASE ====================
function createPurchase($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $pdo->beginTransaction();
        $po = 'PO'.date('YmdHis').rand(100,999);
        $stmt = $pdo->prepare("INSERT INTO purchase_orders (po_number,dealer_id,branch_id,total_amount,discount_amount,grand_total,created_by) VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$po,$data['dealer_id'],$data['branch_id'],$data['total_amount'],$data['discount_amount'],$data['grand_total'],$data['created_by']??1]);
        $poid = $pdo->lastInsertId();
        foreach ($data['items'] as $item) {
            $pdo->prepare("INSERT INTO purchase_items (purchase_order_id,product_id,quantity,unit_price,discount_percentage,total) VALUES (?,?,?,?,?,?)")->execute([$poid,$item['product_id'],$item['quantity'],$item['unit_price'],$item['discount_percentage'],$item['total']]);
            $pdo->prepare("UPDATE branch_stock SET quantity=quantity+? WHERE branch_id=? AND product_id=?")->execute([$item['quantity'],$data['branch_id'],$item['product_id']]);
        }
        $pdo->commit();
        echo json_encode(['success'=>true,'message'=>'Purchase completed','po_number'=>$po]);
    } catch(Exception $e) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function getPurchases($pdo) {
    $stmt = $pdo->query("SELECT po.*,d.name as dealer_name,b.branch_name FROM purchase_orders po JOIN dealers d ON po.dealer_id=d.id JOIN branches b ON po.branch_id=b.id ORDER BY po.created_at DESC LIMIT 50");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

// ==================== STOCK TRANSFER ====================
function transferStock($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $pdo->beginTransaction();
        $sf = $pdo->prepare("SELECT id FROM branches WHERE branch_name=?");
        $sf->execute([$data['from_branch']]); $fb = $sf->fetch();
        $sf->execute([$data['to_branch']]);   $tb = $sf->fetch();
        if (!$fb||!$tb) throw new Exception('Invalid branch names');
        $cs = $pdo->prepare("SELECT quantity FROM branch_stock WHERE branch_id=? AND product_id=?");
        $cs->execute([$fb['id'],$data['product_id']]); $stock = $cs->fetch();
        if (!$stock||$stock['quantity']<$data['quantity']) throw new Exception('Insufficient stock');
        $pdo->prepare("UPDATE branch_stock SET quantity=quantity-? WHERE branch_id=? AND product_id=?")->execute([$data['quantity'],$fb['id'],$data['product_id']]);
        $pdo->prepare("INSERT INTO branch_stock (branch_id,product_id,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+?")->execute([$tb['id'],$data['product_id'],$data['quantity'],$data['quantity']]);
        $tn = 'TRF'.date('YmdHis').rand(100,999);
        $pdo->prepare("INSERT INTO stock_transfers (transfer_number,from_branch_id,to_branch_id,product_id,quantity,transferred_by) VALUES (?,?,?,?,?,?)")->execute([$tn,$fb['id'],$tb['id'],$data['product_id'],$data['quantity'],$data['transferred_by']]);
        $pdo->commit();
        echo json_encode(['success'=>true,'message'=>'Stock transferred successfully','transfer_number'=>$tn]);
    } catch(Exception $e) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function getStockTransfers($pdo) {
    $stmt = $pdo->query("SELECT st.*,fb.branch_name as from_branch_name,tb.branch_name as to_branch_name,p.name as product_name,u.full_name as transferred_by_name FROM stock_transfers st JOIN branches fb ON st.from_branch_id=fb.id JOIN branches tb ON st.to_branch_id=tb.id JOIN products p ON st.product_id=p.id LEFT JOIN users u ON st.transferred_by=u.id ORDER BY st.created_at DESC LIMIT 100");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

// ==================== CUSTOMERS ====================
function getCustomers($pdo) {
    // Returns all customer fields including new ones
    $stmt = $pdo->query("SELECT c.*,u.username as created_by_name FROM customers c LEFT JOIN users u ON c.created_by=u.id ORDER BY c.id DESC");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

function createCustomer($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $code = 'CUST'.date('Ymd').rand(1000,9999);
        $stmt = $pdo->prepare("INSERT INTO customers (customer_code,name,phone,email,address,customer_type,credit_limit,created_by) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$code,$data['name'],$data['phone']??'',$data['email']??'',$data['address']??'',$data['customer_type']??'normal',$data['credit_limit']??0,$data['created_by']??1]);
        echo json_encode(['success'=>true,'message'=>'Customer added','customer_code'=>$code]);
    } catch(Exception $e) { echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function updateCreditLimit($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    $stmt = $pdo->prepare("UPDATE customers SET credit_limit=? WHERE id=?");
    if ($stmt->execute([$data['credit_limit'],$data['customer_id']]))
        echo json_encode(['success'=>true,'message'=>'Credit limit updated']);
    else
        echo json_encode(['success'=>false,'message'=>'Update failed']);
}

// NEW: Update discount % only (inline)
function updateCustomerDiscount($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    $stmt = $pdo->prepare("UPDATE customers SET discount_percentage=? WHERE id=?");
    if ($stmt->execute([$data['discount_percentage'],$data['customer_id']]))
        echo json_encode(['success'=>true,'message'=>'Discount updated']);
    else
        echo json_encode(['success'=>false,'message'=>'Update failed']);
}

// NEW: Admin saves all customer settings at once
function updateCustomerSettings($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $stmt = $pdo->prepare("UPDATE customers SET credit_limit=?, discount_percentage=?, discount_payment_types=?, manager_can_discount=? WHERE id=?");
        $stmt->execute([
            $data['credit_limit'],
            $data['discount_percentage'],
            $data['discount_payment_types'],   // JSON string e.g. '["cash","credit"]'
            $data['manager_can_discount'],     // 0 or 1
            $data['customer_id']
        ]);
        echo json_encode(['success'=>true,'message'=>'Customer settings saved']);
    } catch(Exception $e) {
        echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    }
}

// ==================== SALES ====================
function createInvoice($pdo) {
    $data = json_decode(file_get_contents('php://input'), true);
    try {
        $pdo->beginTransaction();
        // Credit limit check
        if ($data['payment_type'] == 'credit') {
            $s = $pdo->prepare("SELECT credit_limit,outstanding_balance FROM customers WHERE id=?");
            $s->execute([$data['customer_id']]); $cust = $s->fetch();
            $newOut = ($cust['outstanding_balance']??0) + $data['grand_total'];
            if ($newOut > $cust['credit_limit'] && $cust['credit_limit'] > 0)
                throw new Exception('Credit limit exceeded');
        }
        $inv = 'INV'.date('YmdHis').rand(100,999);
        $stmt = $pdo->prepare("INSERT INTO sales_invoices (invoice_number,customer_id,branch_id,subtotal,discount_amount,discount_percentage,grand_total,payment_type,created_by) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$inv,$data['customer_id'],$data['branch_id'],$data['subtotal'],$data['discount_amount']??0,$data['discount_percentage']??0,$data['grand_total'],$data['payment_type'],$data['created_by']??1]);
        $iid = $pdo->lastInsertId();
        foreach ($data['items'] as $item) {
            $pdo->prepare("INSERT INTO sales_items (invoice_id,product_id,quantity,unit_price,total) VALUES (?,?,?,?,?)")->execute([$iid,$item['product_id'],$item['quantity'],$item['unit_price'],$item['total']]);
            $pdo->prepare("UPDATE branch_stock SET quantity=quantity-? WHERE branch_id=? AND product_id=?")->execute([$item['quantity'],$data['branch_id'],$item['product_id']]);
        }
        if ($data['payment_type']=='credit') {
            $pdo->prepare("UPDATE customers SET outstanding_balance=COALESCE(outstanding_balance,0)+? WHERE id=?")->execute([$data['grand_total'],$data['customer_id']]);
        }
        $pdo->commit();
        echo json_encode(['success'=>true,'message'=>'Invoice created','invoice_number'=>$inv]);
    } catch(Exception $e) { $pdo->rollBack(); echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
}

function getInvoices($pdo) {
    $stmt = $pdo->query("SELECT si.*,c.name as customer_name,b.branch_name FROM sales_invoices si JOIN customers c ON si.customer_id=c.id JOIN branches b ON si.branch_id=b.id ORDER BY si.created_at DESC LIMIT 100");
    echo json_encode(['success'=>true,'data'=>$stmt->fetchAll()]);
}

// ==================== REPORTS ====================
function getDashboardStats($pdo) {
    $stats = [];
    $stats['total_products']  = $pdo->query("SELECT COUNT(*) as t FROM products")->fetch()['t'];
    $stats['today_sales']     = $pdo->query("SELECT COUNT(*) as t FROM sales_invoices WHERE DATE(created_at)=CURDATE()")->fetch()['t'];
    $stats['total_customers'] = $pdo->query("SELECT COUNT(*) as t FROM customers")->fetch()['t'];
    $stats['total_outstanding']=$pdo->query("SELECT COALESCE(SUM(outstanding_balance),0) as t FROM customers")->fetch()['t'];
    $stats['total_branches']  = $pdo->query("SELECT COUNT(*) as t FROM branches")->fetch()['t'];
    $stats['total_dealers']   = $pdo->query("SELECT COUNT(*) as t FROM dealers")->fetch()['t'];
    echo json_encode(['success'=>true,'data'=>$stats]);
}

function getProfitReport($pdo) {
    $period = $_GET['period'] ?? 'daily';
    $cond = match($period) {
        'daily'   => "DATE(si.created_at)=CURDATE()",
        'weekly'  => "si.created_at >= DATE_SUB(CURDATE(),INTERVAL 7 DAY)",
        'monthly' => "MONTH(si.created_at)=MONTH(CURDATE()) AND YEAR(si.created_at)=YEAR(CURDATE())",
        'yearly'  => "YEAR(si.created_at)=YEAR(CURDATE())",
        default   => "DATE(si.created_at)=CURDATE()"
    };
    $stmt = $pdo->query("SELECT COALESCE(SUM(si.grand_total),0) as total_revenue,COALESCE(SUM(si_items.total_cost),0) as total_cost,COALESCE(SUM(si.grand_total)-SUM(si_items.total_cost),0) as total_profit FROM sales_invoices si LEFT JOIN (SELECT sii.invoice_id,SUM(p.purchase_price*sii.quantity) as total_cost FROM sales_items sii JOIN products p ON sii.product_id=p.id GROUP BY sii.invoice_id) si_items ON si.id=si_items.invoice_id WHERE $cond AND si.payment_status='paid'");
    echo json_encode(['success'=>true,'data'=>$stmt->fetch()]);
}

// ==================== CATEGORIES & BRANDS ====================
function getCategories($pdo) {
    echo json_encode(['success'=>true,'data'=>$pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll()]);
}
function getBrands($pdo) {
    echo json_encode(['success'=>true,'data'=>$pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll()]);
}