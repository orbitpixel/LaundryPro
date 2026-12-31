<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/accounts.php';
require dirname(__DIR__) . '/app/auth.php';
require dirname(__DIR__) . '/app/addresses.php';
require dirname(__DIR__) . '/app/views.php';
require dirname(__DIR__) . '/app/account_views.php';
require dirname(__DIR__) . '/app/catalog.php';
require dirname(__DIR__) . '/app/catalog_views.php';
require dirname(__DIR__) . '/app/bookings.php';
require dirname(__DIR__) . '/app/booking_views.php';
require dirname(__DIR__) . '/app/order_management.php';
require dirname(__DIR__) . '/app/order_management_views.php';
require dirname(__DIR__) . '/app/billing.php';
require dirname(__DIR__) . '/app/branding.php';
require dirname(__DIR__) . '/app/billing_views.php';
require dirname(__DIR__) . '/app/reports.php';
require dirname(__DIR__) . '/app/report_views.php';
require dirname(__DIR__) . '/app/notifications.php';
require dirname(__DIR__) . '/app/notification_views.php';
require dirname(__DIR__) . '/app/manager_pickups.php';
require dirname(__DIR__) . '/app/manager_pickup_views.php';
require dirname(__DIR__) . '/app/pwa_install.php';

try {
    $route = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'home';
    // Public PWA metadata contains the trading name only, without creating a session.
    if ($route === 'manifest') app_manifest_response();
    start_web_session();
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post) require_csrf();
    $user = current_user();
    if ($route==='pwa-install-state') pwa_install_response($user,$post);
    $errors = [];
    $values = [];
    if ($route === 'home') {
        redirect($user ? ($user['role'] === 'owner' ? 'admin' : 'dashboard') : 'login');
    }
    if (in_array($route,['login','owner-login','register'],true)) {
        if ($user) redirect($user['role'] === 'owner' ? 'admin' : 'dashboard');
        if ($post) {
            $values = ['name'=>field('name'),'phone'=>field('phone')];
            $phone = normalized_phone($values['phone']);
            $password = password_field('password');
            if ($route === 'register') {
                if (!$phone) $errors[] = 'Enter a valid Indian mobile number.';
                if (!account_name_valid($values['name'])) $errors[] = 'Enter your full name (up to 100 bytes).';
                if (!valid_password($password)) $errors[] = 'Choose a password of 6–72 bytes.';
                if ($password !== password_field('confirm_password')) $errors[] = 'Passwords do not match.';
                if (!$errors) {
                    try {
                        $stmt = db()->prepare("INSERT INTO users(name,phone,password_hash,role) VALUES(?,?,?,'customer')");
                        $stmt->execute([$values['name'],$phone,password_hash($password,PASSWORD_DEFAULT)]);
                        if (!sign_in(['id'=>db()->lastInsertId(),'role'=>'customer'],field('remember') === '1')) {
                            flash('Your account access has changed. Please sign in again.','warning');
                            redirect('login');
                        }
                        flash('Welcome! Add your first pickup address.');
                        redirect('addresses');
                    } catch (PDOException $ex) {
                        if ($ex->getCode() !== '23000') throw $ex;
                        $errors[] = 'An account could not be created with this number. If you already registered, sign in.';
                    }
                }
            } else {
                $keys = login_keys($phone ?? 'invalid');
                if (!login_allowed($keys)) {
                    $errors[] = 'Too many sign-in attempts. Try again in 15 minutes.';
                } else {
                    log_attempt($keys);
                    $stmt = db()->prepare(account_select('u.*').' WHERE u.phone=? AND u.role=?');
                    $stmt->execute([$phone ?? '',$route === 'owner-login' ? 'owner' : 'customer']);
                    $found = $stmt->fetch();
                    // Use a dummy hash for missing users to reduce timing differences.
                    $hash = $found['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
                    $valid = ($route==='owner-login'?valid_owner_password($password):valid_password($password)) && password_verify($password,$hash);
                    if (!$found || !$valid || $found['account_state']!=='active') {
                        $errors[] = 'The mobile number or password is incorrect.';
                    } else {
                        if (password_needs_rehash($hash,PASSWORD_DEFAULT)) {
                            $newHash=password_hash($password,PASSWORD_DEFAULT);
                            $stmt = db()->prepare('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?');
                            $stmt->execute([$newHash,$found['id'],$found['password_hash']]);
                            if ($stmt->rowCount()===1) $found['password_hash']=$newHash;
                        }
                        if (sign_in($found,field('remember') === '1')) redirect($found['role'] === 'owner' ? 'admin' : 'dashboard');
                        $errors[]='The mobile number or password is incorrect.';
                    }
                }
            }
        }
        auth_view($route,$errors,$values);
    } elseif ($route === 'logout') {
        if (!$post) { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
        $owner = $user && $user['role'] === 'owner';
        sign_out();
        redirect($owner ? 'owner-login' : 'login');
    } elseif ($route === 'dashboard') {
        $user = require_role('customer');
        customer_dashboard($user,address_list((int)$user['id']));
    } elseif ($route === 'addresses') {
        $user = require_role('customer');
        addresses_view($user,address_list((int)$user['id']));
    } elseif ($route === 'address-edit') {
        $user = require_role('customer');
        $raw = $_GET['id'] ?? null;
        $id = $raw === null ? null : filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id === false || ($id !== null && !($values = address_get($id,(int)$user['id'])))) {
            http_response_code(404); exit('Address not found.');
        }
        if ($post) {
            [$values,$errors] = address_values();
            if (!$errors) {
                address_save((int)$user['id'],$id,$values);
                flash($id === null ? 'Address added.' : 'Address updated.');
                redirect('addresses');
            }
        }
        address_form($user,$id,$values ?: [],$errors);
    } elseif ($route === 'address-delete') {
        $user = require_role('customer');
        if (!$post) { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
        $id = filter_var(field('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !address_delete($id,(int)$user['id'])) { http_response_code(404); exit('Address not found.'); }
        flash('Address deleted.');
        redirect('addresses');
    } elseif ($route === 'catalog' || $route === 'catalog-edit') {
        $user = require_role('owner');
        $section = $_GET['section'] ?? 'categories';
        if (!is_string($section) || !isset(catalog_definitions()[$section])) {
            http_response_code(404); exit('Catalogue section not found.');
        }
        if (!catalog_ready()) {
            catalog_migration_view($user);
        } elseif ($route === 'catalog') {
            if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
            catalog_owner_view($user,$section,catalog_list($section));
        } else {
            $raw = $_GET['id'] ?? null;
            $id = $raw === null ? null : (is_string($raw) ? catalog_id($raw) : null);
            $existing = $id !== null ? catalog_get($section,$id) : null;
            if ($raw !== null && !$existing) { http_response_code(404); exit('Catalogue entry not found.'); }
            $values = $existing ?? [];
            if ($post) {
                [$values,$errors] = catalog_values($section,$existing);
                if (!$errors) {
                    try {
                        catalog_save($section,$id,$values);
                        flash($id === null ? 'Catalogue entry added.' : 'Catalogue entry updated.');
                        redirect('catalog',['section'=>$section]);
                    } catch (PDOException $ex) {
                        if ($ex->getCode() !== '23000') throw $ex;
                        $errors[] = 'This entry already exists or a related record has changed. Check the catalogue and try again.';
                    }
                }
            }
            catalog_form($user,$section,$id,$values,$errors);
        }
    } elseif ($route === 'price-list') {
        $user = require_role('customer');
        if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
        if (!catalog_ready()) catalog_migration_view($user);
        else catalog_customer_view($user,catalog_customer_prices());
    } elseif ($route === 'book-pickup') {
        $user = require_role('customer');
        $userId = (int)$user['id'];
        if (manager_pickups_ready()) {
            if ($post) {
                $token=field('pickup_token');
                if (pickup_request_existing($userId,$token)!==null) redirect('pickup-requests');
                [$values,$errors]=pickup_request_values();
                if (booking_find_quote($token)===null) $errors[]='The request form expired. Try again.';
                if (!$errors) {
                    try {
                        pickup_request_create($userId,$token,$values);
                        unset($_SESSION['booking_quotes'][$token]);
                        flash('Pickup requested. The manager will count your clothes at collection.');
                        redirect('pickup-requests');
                    } catch (DomainException $ex) {$errors[]=$ex->getMessage();}
                }
                unset($_SESSION['booking_quotes'][$token]);
            }
            pickup_request_form($user,$values,$errors);
        } elseif (!catalog_ready() || !booking_ready()) {
            booking_migration_view($user);
        } else {
            if ($post) {
                $token = field('booking_token');
                // Handle replay before checking the quote (successful quotes are removed).
                $existing = booking_existing($userId,$token);
                if ($existing !== null) redirect('order-detail',['id'=>$existing]);
                [$values,$errors] = booking_values();
                $quote = booking_find_quote($token);
                if ($quote === null) $errors[] = 'The price quote expired. Review the current rates before submitting again.';
                if (!$errors) {
                    try {
                        $orderId = booking_create($userId,$token,$values,$quote);
                        unset($_SESSION['booking_quotes'][$token]);
                        flash('Pickup requested successfully. The owner can review your order.');
                        redirect('order-detail',['id'=>$orderId]);
                    } catch (DomainException $ex) {
                        $errors[] = $ex->getMessage();
                    }
                }
                unset($_SESSION['booking_quotes'][$token]);
            }
            booking_form($user,address_list($userId),catalog_customer_prices(),$values,$errors);
        }
    } elseif (in_array($route,['pickup-requests','pickup-cancel','manager-order','delivery-queue','guest-invite','activate-customer'],true)) {
        if (in_array($route,['manager-order','delivery-queue','guest-invite'],true)) $user=require_role('owner');
        elseif ($route!=='activate-customer'&&!$user) {http_response_code(403);exit('Sign in required.');}
        if ($route==='activate-customer'&&$user) redirect($user['role']==='owner'?'admin':'dashboard');
        if (!manager_pickups_ready()) {
            if ($user) manager_setup_view($user);
            else {http_response_code(503);exit('Customer activation is not available yet.');}
        } elseif ($route==='pickup-requests') {
            if ($post) {http_response_code(405);exit('Method not allowed.');}
            $filter=$_GET['status']??'pending';$filter=is_string($filter)&&in_array($filter,['pending','converted','cancelled','all'],true)?$filter:'pending';
            $raw=$_GET['page']??'1';$page=is_string($raw)?(catalog_id($raw)??1):1;
            $todayOnly=$user['role']==='owner'&&($_GET['day']??'')==='today';
            [$rows,$page,$pages]=pickup_request_list($user,$filter,$page,$todayOnly);
            pickup_request_queue($user,$rows,$filter,$page,$pages,$todayOnly);
        } elseif ($route==='pickup-cancel') {
            if (!$post) {http_response_code(405);exit('Method not allowed.');}
            $id=catalog_id(field('id'));if (!$id) {http_response_code(404);exit('Pickup request not found.');}
            try {pickup_request_cancel($user,$id);flash('Pickup request cancelled.');}
            catch (OutOfBoundsException $ex) {http_response_code(404);exit('Pickup request not found.');}
            catch (DomainException $ex) {flash($ex->getMessage(),'warning');}
            redirect('pickup-requests');
        } elseif ($route==='delivery-queue') {
            if ($post) {http_response_code(405);exit('Method not allowed.');}
            $todayOnly=($_GET['day']??'')==='today';
            manager_delivery_view($user,manager_delivery_queue($todayOnly),$todayOnly);
        } elseif ($route==='guest-invite') {
            if (!$post) {http_response_code(405);exit('Method not allowed.');}
            $id=catalog_id(field('id'));if (!$id||!customer_get($id)) {http_response_code(404);exit('Customer not found.');}
            if (field('confirm')!=='1') {http_response_code(400);exit('Confirm the customer identity first.');}
            try {$code=manager_guest_invite($id);flash('One-time activation code (valid 24 hours): '.$code.'. Give this privately to the verified customer only.');}
            catch (DomainException $ex) {flash($ex->getMessage(),'warning');}
            redirect('customer-edit',['id'=>$id]);
        } elseif ($route==='activate-customer') {
            if ($post) {
                $values=['phone'=>field('phone')];$phone=normalized_phone($values['phone']);$password=password_field('password');
                $keys=login_keys($phone??'invalid');
                if (!login_allowed($keys)) $errors[]='Too many attempts. Try again in 15 minutes.';
                else {
                    log_attempt($keys);
                    if (!$phone||!valid_password($password)||$password!==password_field('confirm_password')) $errors[]='Enter a valid mobile number and matching password of 6–72 bytes.';
                    elseif (!manager_guest_activate($phone,strtolower(field('code')),$password)) $errors[]='The mobile number or activation code is incorrect or expired.';
                    else {flash('Account activated. Sign in to view your orders.');redirect('login');}
                }
            }
            manager_activation_view($errors,$values);
        } else {
            $mode=$_GET['mode']??'pickup';
            if (!is_string($mode)||!in_array($mode,['pickup','walkin'],true)) {http_response_code(404);exit('Unknown order type.');}
            $raw=$_GET['request']??null;$request=null;$customer=null;$phone='';$searched=false;
            if ($post&&field('step')==='create'&&($existing=manager_order_existing(field('booking_token')))) redirect('order-detail',['id'=>$existing]);
            if ($raw!==null) {
                $rid=is_string($raw)?catalog_id($raw):null;
                if (!$rid||!($request=pickup_request_get($user,$rid))) {http_response_code(404);exit('Pickup request not found.');}
                if ($request['status']==='converted') redirect('order-detail',['id'=>$request['order_id']]);
                if ($request['status']!=='pending') {flash('This request is no longer pending.','warning');redirect('pickup-requests');}
                $mode='pickup';$phone=$request['customer_phone'];$customer=manager_customer_phone($phone);$searched=true;
            } elseif ($post) {
                $phone=normalized_phone(field('phone'))??field('phone');
                if (!normalized_phone($phone)) $errors[]='Enter a valid Indian mobile number.';
                else {$customer=manager_customer_phone($phone);$searched=true;}
            }
            if ($customer&&($customer['role']!=='customer'||$customer['account_state']!=='active')) $errors[]='This mobile number belongs to the owner or a disabled/archived customer.';
            if ($post&&field('step')==='create'&&$searched) {
                [$values,$validation]=manager_order_values($mode,$customer,$request);
                $errors=array_merge($errors,$validation);$token=field('booking_token');$quote=booking_find_quote($token);
                if ($request&&($values['phone']!==$phone||$values['customer_id']!==(int)$request['user_id'])) $errors[]='Pickup request customer changed. Reload and try again.';
                if ($quote===null) $errors[]='The price quote expired. Review the current rates before submitting again.';
                if (!$errors) {
                    try {
                        $id=manager_order_create($user,$mode,$request,$token,$values,$quote);
                        unset($_SESSION['booking_quotes'][$token]);flash('Clothes collected. Order created successfully.');
                        redirect('order-detail',['id'=>$id]);
                    } catch (DomainException|OutOfBoundsException $ex) {$errors[]=$ex->getMessage();}
                }
                unset($_SESSION['booking_quotes'][$token]);
            }
            manager_order_view($user,$mode,$customer,$request,$phone,$searched,$values,$errors);
        }
    } elseif ($route === 'payment-settings') {
        $user = require_role('owner');
        if (!booking_ready() || !operations_ready()) operations_migration_view($user);
        else {
            $values=payment_settings();
            if ($post) {
                [$values,$errors]=payment_settings_values();
                if (!$errors) {
                    payment_settings_save((int)$user['id'],$values);
                    flash('Payment settings saved.');
                    redirect('payment-settings');
                }
            }
            payment_settings_view($user,$values,$errors);
        }
    } elseif ($route === 'order-action') {
        if (!$post) { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
        if (!$user) { http_response_code(403); exit('Sign in required.'); }
        $action=field('action');
        $allowed=$user['role']==='owner'?['status','verify','reject','reset']:['select','submit'];
        $actionId=catalog_id(field('id'));
        if ($user['role']==='owner'&&$actionId&&in_array($action,['select','submit'],true)&&manager_order_meta($actionId)) $allowed[]=$action;
        if (!in_array($action,$allowed,true)) {
            http_response_code(403); exit('Action not allowed.');
        }
        if (!booking_ready() || !operations_ready()) operations_migration_view($user);
        else {
            $id=catalog_id(field('id'));
            if (!$id || !booking_order($user,$id)) { http_response_code(404); exit('Order not found.'); }
            $input=[];
            foreach (['current','next','reason','confirm','method','utr'] as $key) $input[$key]=field($key);
            try {
                flash(order_action($user,$id,$action,$input));
            } catch (DomainException $ex) {
                flash($ex->getMessage(),'warning');
            }
            redirect('order-detail',['id'=>$id]);
        }
    } elseif ($route === 'billing-settings') {
        $user=require_role('owner');
        if (!booking_ready()||!operations_ready()||!billing_ready()) billing_migration_view($user);
        else {
            $values=billing_settings()??[];
            if ($post) {
                [$values,$errors]=billing_settings_validate($_POST);
                if (!$errors) {
                    billing_save_settings((int)$user['id'],$values);
                    flash('Business details saved.');
                    redirect('billing-settings');
                }
            }
            billing_settings_view($user,$values,$errors);
        }
    } elseif ($route === 'invoice-prefix-settings') {
        $user=require_role('owner');
        if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
        if (!billing_ready()||!billing_invoice_prefix_ready()) { flash('Import database/migrations/008_invoice_prefix.sql to set an invoice prefix.','warning'); redirect('billing-settings'); }
        $raw=field('invoice_prefix');
        $prefix=billing_prefix_normalize($raw);
        if ($prefix===null) {
            flash('Enter an invoice prefix of up to 24 letters, digits and hyphens, with no spaces.','warning');
            redirect('billing-settings');
        }
        billing_save_invoice_prefix((int)$user['id'],$prefix);
        flash('Invoice prefix saved.');
        redirect('billing-settings');
    } elseif ($route === 'billing-documents') {
        $user=require_role('owner');
        if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
        if (!booking_ready()||!operations_ready()||!billing_ready()) billing_migration_view($user);
        else {
            $filterRaw=$_GET['filter']??'all';
            $filter=is_string($filterRaw)&&in_array($filterRaw,['all','issued','receipts','void','missing'],true)?$filterRaw:'all';
            $pageRaw=$_GET['page']??'1';
            $page=is_string($pageRaw)?(catalog_id($pageRaw)??1):1;
            [$rows,$page,$pages]=billing_list($page,$filter);
            billing_list_view($user,$rows,$page,$pages,$filter);
        }
    } elseif ($route === 'billing-issue') {
        $user=require_role('owner');
        if (!$post) { http_response_code(405); header('Allow: POST'); exit('Method not allowed.'); }
        if (!booking_ready()||!operations_ready()||!billing_ready()) billing_migration_view($user);
        else {
            $id=catalog_id(field('id'));
            if (!$id||!booking_order($user,$id)) { http_response_code(404); exit('Order not found.'); }
            try { flash(billing_issue_order($id,(int)$user['id'])); }
            catch (DomainException $ex) { flash($ex->getMessage(),'warning'); }
            redirect('order-detail',['id'=>$id]);
        }
    } elseif ($route === 'billing-document') {
        if (!$user) { flash('Please sign in to continue.','info'); redirect('login'); }
        if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
        $idRaw=$_GET['id']??'';$type=$_GET['type']??'';
        $id=is_string($idRaw)?catalog_id($idRaw):null;
        if (!$id||!is_string($type)||!in_array($type,['invoice','receipt'],true)) { http_response_code(404); exit('Document not found.'); }
        if (!booking_ready()||!operations_ready()||!billing_ready()) billing_migration_view($user);
        else {
            $record=billing_get_document($user,$id,$type);
            if (!$record) { http_response_code(404); exit('Document not found.'); }
            billing_preview($user,$record);
        }
    } elseif ($route === 'orders' || $route === 'order-detail') {
        if (!$user) { flash('Please sign in to continue.','info'); redirect('login'); }
        if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
        if (!booking_ready()) {
            booking_migration_view($user);
        } elseif ($route === 'orders') {
            $pageRaw = $_GET['page'] ?? '1';
            $page = is_string($pageRaw) ? (catalog_id($pageRaw) ?? 1) : 1;
            $filterRaw=$_GET['payment']??'';
            $filter=$user['role']==='owner'&&is_string($filterRaw)&&in_array($filterRaw,['unpaid','pending','paid'],true)&&operations_ready()?$filterRaw:'';
            $statusRaw=$_GET['order_status']??'';
            $statusFilter=$user['role']==='owner'&&manager_pickups_ready()&&is_string($statusRaw)&&in_array($statusRaw,['active','delivered'],true)?$statusRaw:'';
            [$orders,$page,$pages] = booking_orders($user,$page,$filter,$statusFilter);
            booking_list_view($user,$orders,$page,$pages,$filter,$statusFilter);
        } else {
            $idRaw = $_GET['id'] ?? '';
            $id = is_string($idRaw) ? catalog_id($idRaw) : null;
            $order = $id !== null ? booking_order($user,$id) : null;
            if (!$order) { http_response_code(404); exit('Order not found.'); }
            booking_detail_view($user,$order);
        }
    } elseif ($route === 'reports' || $route === 'reports-export') {
        $user=require_role('owner');
        if ($post) { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
        if (!booking_ready()||!operations_ready()) operations_migration_view($user);
        else {
            try { $range=report_range($_GET); }
            catch (DomainException $ex) {
                http_response_code(400);
                if ($route==='reports-export') exit($ex->getMessage());
                $range=report_range([]);
                reports_view($user,$range,null,[$ex->getMessage()]);
                exit;
            }
            if ($route==='reports-export') {
                $type=$_GET['type']??'';
                if (!is_string($type)||!isset(report_export_types()[$type])) { http_response_code(404); exit('Report not found.'); }
                report_export($type,$range);
            }
            reports_view($user,$range,report_data($range));
        }
    } elseif (in_array($route,['notifications','notifications-summary','notifications-open','notifications-read-all'],true)) {
        if (!$user) { http_response_code(403); exit('Sign in required.'); }
        $method=$_SERVER['REQUEST_METHOD'];
        $write=in_array($route,['notifications-open','notifications-read-all'],true);
        if ($method!==($write?'POST':'GET')) { http_response_code(405); header('Allow: '.($write?'POST':'GET')); exit('Method not allowed.'); }
        $recipient=(int)$user['id'];
        if ($route==='notifications-summary') {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(notification_summary($recipient)+['session'=>hash('sha256',csrf_token())],JSON_THROW_ON_ERROR); exit;
        }
        $summary=notification_summary($recipient);
        if ($write) {
            if (!$summary['available']) { http_response_code(409); exit('Notifications are not enabled.'); }
            if ($route==='notifications-open') {
                $id=field('id');
                if (!notification_id_valid($id)||$id==='0'||!($order=notification_open($user,(int)$id))) { http_response_code(404); exit('Notification not found.'); }
                redirect('order-detail',['id'=>$order]);
            }
            $latest=field('latest');
            if (!notification_id_valid($latest)) { http_response_code(400); exit('Invalid notification marker.'); }
            notification_mark_all($recipient,$latest);
            redirect('notifications');
        }
        $unread=($_GET['filter']??'')==='unread';
        $raw=$_GET['page']??'1';
        $page=is_string($raw)?(catalog_id($raw)??1):1;
        [$rows,$page,$pages]=$summary['available']?notification_list($recipient,$unread,$page):[[],1,1];
        notifications_view($user,$rows,$page,$pages,$unread,$summary);
    } elseif ($route==='owner-profile') {
        $user=require_role('owner');
        if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) { http_response_code(405); header('Allow: GET, POST'); exit('Method not allowed.'); }
        $name=$user['name'];
        if ($post) {
            $name=field('name');
            if (account_name_valid($name)) {
                owner_profile_save((int)$user['id'],$name);
                flash('Profile updated.');
                redirect('owner-profile');
            }
            $errors[]='Enter a valid profile name (up to 100 bytes).';
        }
        owner_profile_view($user,$name,$errors);
    } elseif (in_array($route,['customers','customer-create','customer-edit','customer-state','customer-password-reset','customer-address-edit','customer-address-delete'],true)) {
        $user=require_role('owner');
        $method=$_SERVER['REQUEST_METHOD'];
        $writeOnly=in_array($route,['customer-state','customer-password-reset','customer-address-delete'],true);
        $allowed=$writeOnly?['POST']:($route==='customers'?['GET']:['GET','POST']);
        if (!in_array($method,$allowed,true)) { http_response_code(405); header('Allow: '.implode(', ',$allowed)); exit('Method not allowed.'); }
        if (!accounts_ready()) { accounts_migration_view($user); }
        elseif ($route==='customers') {
            $raw=$_GET['q']??'';$query=is_string($raw)?trim($raw):'';
            $state=$_GET['status']??'all';$pageRaw=$_GET['page']??'1';
            if (!is_string($raw)||strlen($query)>100||!preg_match('//u',$query)||!is_string($state)||!in_array($state,['all','active','disabled','archived'],true)) { http_response_code(400); exit('Invalid customer search.'); }
            $page=is_string($pageRaw)?(catalog_id($pageRaw)??1):1;
            [$rows,$page,$pages,$total]=customer_list($query,$state,$page);
            customers_view($user,$rows,$query,$state,$page,$pages,$total);
        } elseif ($route==='customer-create') {
            $values=['name'=>'','phone'=>''];
            if ($post) {
                [$values,$errors]=account_values();
                $password=password_field('password');
                if (!valid_password($password)) $errors[]='Choose a password of 6–72 bytes.';
                if ($password!==password_field('confirm_password')) $errors[]='Passwords do not match.';
                if (field('confirm')!=='1') $errors[]='Confirm that you verified the customer’s mobile number and have permission to create the account.';
                if (!$errors) {
                    try {
                        $id=customer_create($values,$password);
                        flash('Customer created. You can add pickup addresses or share the sign-in details privately.');
                        redirect('customer-edit',['id'=>$id]);
                    } catch (DomainException $ex) { $errors[]=$ex->getMessage(); }
                }
            }
            customer_create_view($user,$values,$errors);
        } else {
            $raw=$_GET['id']??'';$id=is_string($raw)?catalog_id($raw):null;
            if (!$id||!($customer=customer_get($id))) { http_response_code(404); exit('Customer not found.'); }
            try {
                if ($route==='customer-state') {
                    $action=field('action');
                    if (!in_array($action,['disable','enable','restore','delete'],true)) { http_response_code(400); exit('Invalid customer action.'); }
                    if ($action==='delete'&&field('confirm')!=='1') { http_response_code(400); exit('Confirm the deletion or archive first.'); }
                    try { $message=customer_change_state($id,$action);flash($message); }
                    catch (DomainException $ex) { flash($ex->getMessage(),'warning');redirect('customer-edit',['id'=>$id]); }
                    if ($message==='Customer deleted.') redirect('customers');
                    redirect('customer-edit',['id'=>$id]);
                } elseif ($route==='customer-password-reset') {
                    if (field('confirm')!=='1') { http_response_code(400); exit('Verify the customer identity first.'); }
                    try {
                        customer_reset_password($id,password_field('password'),password_field('confirm_password'));
                        flash('Customer password reset. All previous sign-ins have been revoked.');
                    } catch (DomainException $ex) { flash($ex->getMessage(),'warning'); }
                    redirect('customer-edit',['id'=>$id]);
                } elseif ($route==='customer-address-delete') {
                    $addressId=catalog_id(field('address_id'));
                    if (!$addressId) { http_response_code(404); exit('Address not found.'); }
                    customer_address_change($id,$addressId,null);
                    flash('Address deleted.');redirect('customer-edit',['id'=>$id]);
                } elseif ($route==='customer-address-edit') {
                    $rawAddress=$_GET['address_id']??null;
                    $addressId=$rawAddress===null?null:(is_string($rawAddress)?catalog_id($rawAddress):null);
                    if ($rawAddress!==null&&(!$addressId||!($values=address_get($addressId,$id)))) { http_response_code(404); exit('Address not found.'); }
                    if ($post) {
                        [$values,$errors]=address_values();
                        if (!$errors) {
                            customer_address_change($id,$addressId,$values);
                            flash($addressId===null?'Address added.':'Address updated.');redirect('customer-edit',['id'=>$id]);
                        }
                    }
                    address_form($user,$addressId,$values,$errors,$customer);
                } else {
                    $values=$customer;
                    if ($post) {
                        [$values,$errors]=account_values();
                        if (!$errors) {
                            try { customer_update($id,$values);flash('Customer updated.');redirect('customer-edit',['id'=>$id]); }
                            catch (DomainException $ex) { $errors[]=$ex->getMessage(); }
                        }
                    }
                    customer_manage_view($user,$customer,$values,$errors,address_list($id),customer_order_count($id));
                }
            } catch (OutOfBoundsException $ex) { http_response_code(404); exit($ex->getMessage()); }
        }
    } elseif ($route === 'admin') {
        $user = require_role('owner');
        $customers = (int)db()->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
        $addresses = (int)db()->query("SELECT COUNT(*) FROM addresses a JOIN users u ON u.id=a.user_id WHERE u.role='customer'")->fetchColumn();
        owner_dashboard($user,$customers,$addresses);
    } else {
        http_response_code(404);
        page_header('Not found',$user);
        echo '<main id="main" class="container py-5"><h1>Page not found</h1><a href="'.e(url()).'">Back to '.e(app_brand_name()).'</a></main>';
        page_footer();
    }
} catch (Throwable $ex) {
    error_log('LaundryPro: ' . get_class($ex) . ' / ' . $ex->getCode());
    if (!headers_sent()) http_response_code(500);
    echo '<h1>Something went wrong</h1><p>Please try again later. If you are setting up the application, check your PHP and database configuration.</p>';
}
