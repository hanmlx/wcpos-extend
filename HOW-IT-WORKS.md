# wcpos-extend 实现原理

一句话：**免费版 WCPOS 里所有「Pro 才做」的判断，都留了一个可以插进去的位置。这个插件不修改任何代码，只是在那些位置上回答「是的，我是 Pro」。**

下面按「一个请求从进来到显示」的顺序拆开。

---

## 一、最核心的事实：Pro 和 Free 的区别只是几个布尔判断

WCPOS 免费版的代码里到处是这样写的：

```php
if ( wcpos_is_pro_active() ) {
    // 放开历史报表 / 多店 / 跨 register
}
```

而这个函数本身（`includes/wcpos-functions.php:251`）只有一行：

```php
function wcpos_is_pro_active(): bool {
    $filtered = apply_filters( 'wcpos_is_pro_active', \defined( 'WCPOS\WooCommercePOSPro\VERSION' ) );
    return (bool) apply_filters_deprecated( 'woocommerce_pos_is_pro_active', array( $filtered ), '2.0.0', 'wcpos_is_pro_active' );
}
```

看清楚这行：**它的返回值是一个 filter 的输出**。默认值是「Pro 常量是否定义」，但 `apply_filters` 意味着任何人都能改。

所以第一步就一行：

```php
add_filter( 'wcpos_is_pro_active', '__return_true', 20 );
```

**服务端所有 Pro 分支当场全部解锁。** 报表范围门（`Report_Scope_Gate`）、Pro 模板目录（`Templates::is_pro_license_active()`）、Analytics 的 edition 字段，全部跟着变。

这就是整个方案的支点：**不是破解，是用它自己留的扩展点。**

---

## 二、但服务端说「是 Pro」不等于客户端认为「是 Pro」

这是最容易漏的一层。客户端（React Native / Expo 应用）跑在浏览器或手机里，它不调 `wcpos_is_pro_active()`，它读的是自己本地数据库里的一个字段。

`monorepo/packages/core/src/hooks/use-app-info.ts:191`：

```ts
license: siteData ? {
    licenseKey: siteData.license?.key,
    isPro: !!siteData.license?.key,      // ← 就这一行
} : undefined,
```

**`isPro` 的真假只取决于 `site.license.key` 有没有值。**

那 `site.license` 从哪来？从服务端的 REST index（`?wcpos=1`）：

`monorepo/packages/query/src/user-db/sites.ts:265`
```ts
if (data.license !== undefined) patch.license = data.license || {};
```

而**免费版从来不写这个字段**（我 grep 过整个 `includes/`，只有读接口 `Settings::get_license_settings()`，没有任何写入点）。

所以第二步：往 index 里塞一个 license。

```php
add_filter( 'rest_index', function ( $response ) {
    if ( empty( $response->data['license'] ) ) {
        $response->data['license'] = array(
            'key' => 'self-hosted', 'status' => 'active',
            'instance' => 'local',  'expiration' => '2099-12-31',
        );
    }
    return $response;
}, 20 );
```

两个细节：

- **优先级 20** —— 免费版自己也挂 `rest_index`（`includes/API.php:92`，优先级 10），我们排在它后面才能保证不被覆盖。
- **`empty()` 检查** —— 如果哪天上游自己开始发 license，我们的注入自动让位，不打架。

### 为什么还要往 boot payload 里塞一份

WordPress 内嵌模式（在后台点「View POS」打开的页面）走的是另一条路：服务端把整个启动数据直接打进 HTML 的 `var initialProps = {...}` 里。这条路**不含 license**，所以首帧 `isPro` 是 false，遮罩会闪一下。

```php
add_filter( 'wcpos_inline_vars', function ( $vars ) {
    if ( empty( $vars['site']['license'] ) ) {
        $vars['site']['license'] = self::license_payload();
    }
    return $vars;
}, 20 );
```

实测：加上这条之后，清空存储冷启动采样 200 次（100ms 间隔），**一次遮罩都没看到**。

---

## 三、有些地方 `apply_filters` 够不到，只能定义常量

免费版里还有一批判断是这样写的：

```php
if ( ! defined( 'WCPOS\WooCommercePOSPro\VERSION' ) ) {
    // 加一个 "Upgrade to Pro" 链接
}
```

`defined()` **没法用 filter 改**。所以只能真的定义那个常量：

```php
define( 'WCPOS\WooCommercePOSPro\VERSION', '2.0.99' );
define( 'WCPOS\WooCommercePOSPro\PLUGIN_PATH', __DIR__ . '/' );
```

影响的位置：

| 位置 | 效果 |
|---|---|
| `Admin/Plugins.php:42` | 插件列表行的「Upgrade to Pro」消失 |
| `API/V2/Site.php:79` | `wcpos_pro_version` 出现在站点信息里 |
| `Templates/Frontend.php:277` | bundle 加载器知道这是 Pro 站 |

### 这里有一个必须绕开的陷阱

免费版有这段（`includes/Activator.php:940`）：

```php
if ( class_exists( '\WCPOS\WooCommercePOSPro\Activator' ) ) {
    if ( version_compare( \WCPOS\WooCommercePOSPro\VERSION, MIN_PRO_VERSION /* 1.8.7 */, '<' ) ) {
        deactivate_plugins( \WCPOS\WooCommercePOSPro\PLUGIN_FILE );   // 直接停用你
    }
}
```

**如果你定义了 `Activator` 类且版本低于 1.8.7，免费版会把你的插件停用掉。**

所以：只定义 `VERSION` 和 `PLUGIN_PATH`，**永远不定义 `Activator` 和 `PLUGIN_FILE`**。`VERSION` 钉在 `2.0.99` 作为双保险。

这个「不定义 `PLUGIN_FILE`」后来还变成了另一个用途 —— 见第六节。

---

## 四、把免费版的「免费版限制」摘掉

免费版有一条硬规则：收银台只准用现金和卡。

`includes/Services/Settings/Payment_Gateways_Section.php:72`
```php
public static function register_free_tier_rule(): void {
    add_filter( 'option_' . self::DB_PREFIX . 'payment_gateways', array( __CLASS__, 'free_tier_rule' ) );
}
```

`free_tier_rule()` 会把所有不在 `['pos_cash','pos_card']` 里的网关强行 `enabled = false`。

免费版自己的注释就写了 Pro 怎么解：

> *"The rule is an `option_` filter so Pro can lift it exactly as it does today (`pre_option_` + `remove_all_filters`)."*

所以我们 `remove_filter` 掉它。**但这里有两个坑，我都踩了。**

### 坑 A：时机

免费版把 `register_free_tier_rule()` 挂在 **`init` @10**（`Init::hook_rows()`，理由原文 `'free services must exist before Pro init at 20'`）。

也就是说 `plugins_loaded` 阶段那个 filter **还不存在**，`remove_filter` 静默空转。必须挂 `init` @20 —— 正好是免费版注释里留给 Pro 的槽位。

### 坑 B：回调字符串

`remove_filter` 要求回调**逐字节相同**。免费版注册的是 `array( __CLASS__, 'free_tier_rule' )`，`__CLASS__` 展开**不带**前导 `\`。而 `'\' . FQCN` 带。WordPress 用 `_wp_filter_build_unique_id()` 给回调算 key，带不带反斜杠是两个不同的 key。

```php
$callback = array( \ltrim( $class, '\\' ), 'free_tier_rule' );   // 去掉前导反斜杠
if ( \has_filter( 'option_woocommerce_pos_settings_payment_gateways', $callback ) ) {
    \remove_filter( 'option_woocommerce_pos_settings_payment_gateways', $callback );
}
```

---

## 五、用免费版提供的注册接口加新东西

上面几条都是「改判断」，还有几条是「加东西」，走的是免费版公开的注册函数/action。

### 设置区

`includes/Services/Settings.php:103` 在注册表构建完后 fire 一个 action：

```php
do_action( 'wcpos_register_settings_sections', $registry );
```

**同名 section 是 last-wins**，所以这既是「新增」也是「覆盖」：

```php
add_action( 'wcpos_register_settings_sections', function ( $registry ) {
    $registry->register( new My_License_Section() );   // id() = 'license' → 顶掉免费版的空壳
}, 20 );
```

免费版的 `License_Section` 是个空壳（返回 `[]`），而设置 App 的渲染逻辑是（`packages/settings/src/screens/license/index.tsx:126`）：

```tsx
if (!data?.instance) {
    return <升级卡片 />;
}
```

**缺 `instance` 字段就渲染整张升级卡片** —— 不是「没有 license」，是「字段缺失」。所以我们的 section 必须给 `instance`。

### 支付捕获模式

`includes/wcpos-functions.php:237`（**全局函数**，不是命名空间函数）：

```php
wcpos_register_capture_mode( 'device:example', My_Handler::class );
```

键是 `mode` 或 `mode:provider`。免费版已内置 `manual` / `webview` / `gateway` 三个处理器，所以「键盘收款、网页支付、网关直付」不用自己写。

### 服务端报表

`includes/Services/Reports_Registry.php:116`：

```php
add_filter( 'wcpos_reports', function ( array $reports ) {
    $reports['my_report'] = array(
        'title' => '...', 'scopes' => array( 'session', 'range' ),
        'callback' => array( My_Report::class, 'produce' ),
    );
    return $reports;
} );
```

非法注册会被**丢弃并记日志**，不炸站点。返回的 document 要过 `Report_Document_Validator`（列顺序必须与 `columns` 一致）。

### 后台菜单

POS 子菜单的「Upgrade to Pro」**免费版对它没有 Pro 守卫**（无条件重写 `$submenu[PLUGIN_NAME][0]`）。只能在菜单构建完成后删：

```php
add_action( 'wcpos_register_pos_admin', function () {
    // 移除 label 里含 "Upgrade" 的项，然后 array_values() 重排索引
}, 20 );
```

---

## 六、为什么改了这么多，却「什么都没改」

三条纪律，每条都有机制保证：

### ① 不改免费版文件

所有接缝都是 hook / filter / 公开函数。**免费版目录零改动**，`git merge --ff-only upstream/main` 永远可用。

dev 栈里免费版甚至是**只读挂载**的：

```yaml
- ../../woocommerce-pos:/var/www/html/wp-content/plugins/woocommerce-pos
```

物理上写不进去。

### ② 不写数据库

我实测过：

```sql
SELECT option_name FROM wp_options WHERE option_name LIKE '%extend%';   -- 空
```

`License_Section::write()` 直接返回 `read()`，从不落库。所以**停用插件 = 完全恢复原状**，没有残留。

### ③ 装了正版 Pro 会自动让位

这条是这轮刚补的。Pro 把免费版整个打包进去，所以在 Pro 站上：

```php
class_exists( 'WCPOS\WooCommercePOS\Bootstrap' )      // true（Pro 里的副本）
function_exists( 'wcpos_is_pro_active' )                // true
```

——**和「免费版可用」的判据完全一样**，分不出来。原来会和 Pro 打架（重复注册 license section / 报表 / is_pro filter）。

判别依据就是第三节那个「我们故意从不定义」的常量：

```php
if ( defined( 'WCPOS\WooCommercePOSPro\PLUGIN_FILE' )
    || class_exists( 'WCPOS\WooCommercePOSPro\Activator' ) ) {
    return;   // 真 Pro 在场，本插件停摆
}
```

真 Pro 必然定义 `PLUGIN_FILE`（免费版的 `pro_version_check()` 要读它），而且是在自己的 include 阶段定义的 —— 早于 `plugins_loaded`（我们 boot 的时刻）。所以这个判别是可靠的。

---

## 七、完整数据流

```
浏览器/App 请求 /pos
      │
      ▼
┌─────────────────────────────────────────────┐
│ WordPress + woocommerce-pos（未改一行）      │
│                                             │
│  wcpos_is_pro_active()  ──── filter ────► true
│         │                                   │
│         ├─ Report_Scope_Gate   放行历史     │
│         ├─ Templates::is_pro   读 Pro 模板  │
│         └─ Analytics edition   'pro'        │
│                                             │
│  ?wcpos=1 的 index                          │
│    license: {key:'self-hosted',...}  ◄── 注入
│                                             │
│  initialProps.site.license          ◄── 注入
│                                             │
│  option_payment_gateways                    │
│    free_tier_rule 已被 remove_filter 摘掉   │
│                                             │
│  wcpos_register_settings_sections           │
│    license → 我们的 section（有 instance）   │
│    extended → 新增设置区                     │
│                                             │
│  wcpos_register_capture_mode                │
│    device:example → 我们的 handler           │
│                                             │
│  wcpos_reports                              │
│    extend_example → 我们的报表               │
└─────────────────────────────────────────────┘
      │
      ▼
客户端读 site.license.key → isPro = true
      │
      ▼
Products / Orders / Customers / Coupons / Reports
的 BlurView 遮罩不再渲染，页面正常可用
```

---

## 八、怎么保证以后升级不坏

`wp wcpos-extend seams` 逐个检查 10 个接缝的**两端**：

- 上游那端还在吗（类 / 函数 / 常量存在）
- 我们这端挂上了吗（回调在 hook 上，或效果可见）

只查一边会漏掉真正会咬人的情况（我们的注册掉了，通常是 hook 时序变了）。

```
ok     filter    wcpos_is_pro_active
ok     filter    rest_index
ok     filter    wcpos_inline_vars
ok     filter    wcpos_reports
ok     action    wcpos_register_settings_sections
ok     function  wcpos_register_capture_mode
ok     constant  WCPOS\WooCommercePOSPro\VERSION
ok     class     ...Payment_Gateways_Section
ok     class     ...Abstract_Section
ok     class     ...Abstract_Capture_Mode_Handler
Success: 10 seams present.
```

`drift` = 上游还在、我们掉了；`missing` = 上游改名或删了。两种都只关掉对应功能，不 fatal。

CI 每周一对着上游 tip 跑一次，所以上游一改，最多一周你就知道。
