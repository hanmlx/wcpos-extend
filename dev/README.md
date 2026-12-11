# dev

本地验证栈：WordPress + WooCommerce + WCPOS 免费版 + 本插件。
**WCPOS 免费版从这里挂载，永不写入。**

```bash
./dev/setup.sh          # 一条命令起栈、装 WP/WC、启用两个插件、跑 seam 检查
```

前提：WCPOS 免费版克隆在 `../woocommerce-pos`（相对插件根），即

```
<workspace>/
├── woocommerce-pos/      ← git clone https://github.com/wcpos/woocommerce-pos.git
└── wcpos-extend/         ← 本仓库
```

站点 http://localhost:8899 · admin / admin · POS 在 `/pos`

## 为什么不是 wp-env

`npx @wordpress/env@12 start` 在本机失败：

```
Image wp-env-...-wordpress Building
parsing time "" as "2006-01-02T15:04:05Z07:00": cannot parse "" as "2006"
```

wp-env 12.3.0 解析 `docker compose images` 的 `CreatedAt`，Docker Compose v5.8.1 在该字段
返回空串。等 wp-env 修，或降级 compose。这里用等价的 3 服务 compose 代替，
插件目录的挂载方式与 wp-env 相同。

## PHP 依赖

宿主不需要 PHP / Composer。免费版的运行时依赖（mustache / parsedown / ramsey-uuid）在容器里装：

```bash
docker run --rm -v "${PWD}/../woocommerce-pos":/app -w /app -u "$(id -u):$(id -g)" \
  -e COMPOSER_HOME=/tmp/composer composer:2 install --no-dev --no-interaction
```

类自动加载由免费版自带的 `includes/load-integrity.php` 兜底，不依赖 composer 的 autoload 映射。

## 手动 A/B

```bash
# 关掉本插件，看 Free 的行为
docker compose exec -T cli wp plugin deactivate wcpos-extend
docker compose exec -T cli php -d memory_limit=1024M /usr/local/bin/wp eval \
  'echo var_export( wcpos_is_pro_active(), true );' --allow-root     # → false

# 开回来
docker compose exec -T cli wp plugin activate wcpos-extend
docker compose exec -T cli php -d memory_limit=1024M /usr/local/bin/wp wcpos-extend seams --allow-root
```

## 证据截图

| 文件 | 内容 |
|---|---|
| `evidence/free-mode-blurred.png` | 本插件**关闭**：Customers 页被 BlurView 模糊，中间是 "Upgrade to Pro" 卡片 |
| `evidence/pro-mode-unlocked.png` | 本插件**开启**：同一页，无遮罩，行可读可点 |
| `evidence/pos-home.png` | POS 首页（产品网格 + 购物车列） |

测法：CDP `Storage.clearDataForOrigin` 清空 origin 的全部存储（含 OPFS，site 行就存在那里），
重新登录，再进 `/pos/customers`。这样任何缓存的 site 行都不可能替服务端回答。

## 注意

`wp-core` 是命名卷，`docker compose down` 之后站点数据还在；改 PHP 镜像版本时需要 `down -v` 重建。
