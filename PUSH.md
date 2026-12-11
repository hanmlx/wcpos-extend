# 推到 GitHub（一步）

仓库已经在本地初始化好，两个提交，工作区干净：

```
31356af  feat: self-hosted Pro edition on top of WCPOS Free
11255ad  chore(dev): reproducible stack and A/B evidence
```

## 为什么要你手动执行

这台机器 keychain 里存的 GitHub 凭据已经失效：

```bash
$ curl -H "Authorization: Bearer $TOKEN" https://api.github.com/user
{"message": "Bad credentials", "status": "401"}
```

（`git ls-remote` 能通只是因为公开仓库不需要鉴权；`git push` 会失败。）

## 一条命令

先在 GitHub 网页上建一个**空仓库**（不要勾 README / .gitignore / license），
名字建议 `wcpos-extend`，然后：

```bash
cd /Users/matteocai/development/wcpos/wcpos-extend
git remote add origin https://github.com/hanmlx/wcpos-extend.git
git push -u origin main
```

## 如果 push 仍然要密码

用一个 **Personal Access Token**（classic，勾 `repo`）当密码：

```bash
git remote set-url origin https://<TOKEN>@github.com/hanmlx/wcpos-extend.git
git push -u origin main
git remote set-url origin https://github.com/hanmlx/wcpos-extend.git   # 推完把 token 从 remote 里去掉
```

或者先修好 keychain 里的凭据：

```bash
printf 'protocol=https\nhost=github.com\n\n' | git credential-osxkeychain erase
# 下次 push 会提示输入，用户名填 hanmlx，密码填 token
```

## 推完检查

```bash
git log --oneline -2
git ls-files | wc -l          # 应为 21
```

## 之后每次改完

```bash
cd /Users/matteocai/development/wcpos/wcpos-extend
docker run --rm -v "$PWD":/w -w /w php:8.2-cli php tests/smoke.php   # 33 passed
git add -A && git commit -m "..." && git push
```
