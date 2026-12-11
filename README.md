# wcpos-extend

> 在 **WCPOS 免费版之上** 自己实现 Pro 级能力，同时让 `woocommerce-pos` 永远保持上游纯净镜像。

```
契约测试  33 passed, 0 failed
seam 健康  10 seams present
上游仓库   woocommerce-pos 0 dirty files
```

- 不改免费版一行代码 → `git merge --ff-only upstream/main` 永远成功
- 不 fork 改名重发 → 客户端契约（`wcpos/v2`、`X-WCPOS-Protocol: 3`）不漂移
- 只吃免费版**公开且文档化**的 seam，且每个 seam 都有自动健康检查

---

## 它做什么

| 能力 | 实现 |
|---|---|
| 服务端「是 Pro」 | `add_filter( 'wcpos_is_pro_active', '__return_true' )` |
| 客户端 `isPro` | 往 `?wcpos=1` 的 REST index **和**嵌入 boot payload 注入 `license` |
| 后台不再推销 Pro | 定义 `WCPOS\WooCommercePOSPro\VERSION`（插件行 CTA）+ 移除 POS 子菜单项 |
| License 页不再是空壳 | 用同 id 的 Section 覆盖 Free 的 shim，返回 `instance` |
| 收银台可用任意网关 | `init@20` 摘掉 Free 的 `free_tier_rule` option 过滤器 |
| 终端捕获模式 | `wcpos_register_capture_mode( 'device:example', ... )` |
| 服务端报表 | `wcpos_reports` 注册 `extend_example` |
| 升级后自检 | `wp wcpos-extend seams` 逐条检查 10 个 seam |

## 装法

```bash
ln -s /path/to/wcpos-extend wp-content/plugins/wcpos-extend
```

启用 **WCPOS（免费版）+ WCPOS Extend**。免费版必须先是 active 的，否则本插件只在后台显示一条提示并静默退出（不 fatal）。

## 验证

```bash
# 1. 契约测试：不需要 WordPress，33 条断言
docker run --rm -v "$PWD":/w -w /w php:8.2-cli php tests/smoke.php
# → == result: 33 passed, 0 failed ==

# 2. seam 健康检查：在真实站点上跑，升级上游之后的第一件事
wp wcpos-extend seams
# → Success: 10 seams present.
```

`smoke.php` stub 了本插件真正消费的那一小片免费版契约，断言：hook 注册时序、`free_tier_rule`
真被摘、license 注入形状、boot payload seed、**已有 license 不被覆盖**、settings section 注册、
capture mode 注册、report document 形状合规、**Pro 常量存在但 Activator 不存在**。

`wp wcpos-extend seams` 对每个 seam 查两端：**上游那端还在吗**（类/函数/常量存在）、
**我们这端挂上了吗**（回调在 hook 上，或效果可见）。只查一边会漏掉真正会咬人的情况。

## 文件

| 文件 | 作用 |
|---|---|
| `wcpos-extend.php` | 插件头、常量、PSR-4 自动加载、`plugins_loaded@20` 守卫 |
| `includes/Bootstrap.php` | **所有 seam 的唯一挂载点**。上游升级后只需重读这一个文件 |
| `includes/License/Edition.php` | 定义 Pro 常量（**不定义 Activator**，见下方红线） |
| `includes/License/Pro_Flag.php` | `wcpos_is_pro_active` + REST index / boot payload 的 license |
| `includes/License/License_Section.php` | 覆盖 Free 的空 License shim |
| `includes/Admin/Menu.php` | 移除 POS 子菜单里的 "Upgrade to Pro" |
| `includes/Settings/Extended_Section.php` | 新增一个设置区（示例） |
| `includes/Payments/Device_Capture_Mode.php` | `device:example` 捕获模式骨架 |
| `includes/Reports/Example_Report.php` | 服务端报表 + 合规的 report document |
| `includes/Support/Seam_Check.php` | 10 个 seam 的双端健康检查 |
| `includes/Support/CLI_Command.php` | `wp wcpos-extend seams` |
| `tests/smoke.php` | 33 条契约断言，无 WordPress 依赖 |

## ⚠️ 一条不能碰的红线

`woocommerce-pos/includes/Activator.php:940`：

```php
if ( class_exists( '\WCPOS\WooCommercePOSPro\Activator' ) ) {
    if ( version_compare( \WCPOS\WooCommercePOSPro\VERSION, MIN_PRO_VERSION /* 1.8.7 */, '<' ) ) {
        deactivate_plugins( \WCPOS\WooCommercePOSPro\PLUGIN_FILE );   // 直接停用你
    }
}
```

**可以定义 `VERSION` 和 `PLUGIN_PATH`，永远不要定义 `Activator` 或 `PLUGIN_FILE`。**
`Edition::PRO_VERSION = 2.0.99` 远高于 `MIN_PRO_VERSION`，作为双保险。`smoke.php` 有两条断言盯着。

## 升级上游之后

```bash
./sync-upstream.sh        # 三个 WCPOS fork 快进（在上一级目录）
wp wcpos-extend seams     # 10 个 seam 还在吗
```

`drift` = 上游还在、我们的注册掉了（通常是 hook 时序变了）；
`missing` = 上游把那个扩展点改名或删了。两种都只关掉对应功能，不会 fatal。

## 许可

GPL-3.0+（与 WCPOS 免费版一致）。
