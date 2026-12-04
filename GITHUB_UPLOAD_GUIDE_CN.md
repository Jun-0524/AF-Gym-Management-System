# AF Gym 上传 GitHub 教程（用于实习 Resume）

此文件夹已经清理为公开展示版，不是你电脑上正在运行的完整备份。不要把这里的文件覆盖现有 XAMPP 项目。

## 用 GitHub Desktop 上传

1. 把本 ZIP 解压到你电脑的一个独立文件夹，例如 `C:\Projects\AF-Gym-Management-System`。
2. 安装并登录 GitHub Desktop：https://desktop.github.com/
3. 选择 File → Add Local Repository → Choose；选择解压后的 `AF-Gym-Management-System` 文件夹。
4. 如果提示不是 Git Repository，点击 `Create a repository here`。
5. 选中左边的 Changes，确认 `db.php`、个人 SQL 备份、上传照片、测试账号文件没有在待上传列表里。
6. Summary 写：`Initial commit - AF Gym Management System`，然后点击 `Commit to main`。
7. 点击 `Publish repository`。第一次可以先勾选 **Keep this code private**；检查无敏感资料后再决定改公开。
8. 公开后在 GitHub 仓库页面右侧复制 HTTPS 地址，粘贴到 Resume 的 Projects 或 GitHub 一栏。
9. 未来再更新代码，可在 GitHub Desktop 提交和 Push；不要把本地真实数据库、密码、账户数据加进 Git。

## 如果 GitHub 已经公开上传过敏感文件

仅添加 .gitignore 或删除当前文件，并不能彻底从以前的 Git commit 记录中清除密码。
应先立即修改泄露的密码、密钥，然后清理相关 Git 历史，必要时重建干净的仓库。

## 推荐 Resume 英文描述

**AF Gym Management System | PHP, MySQL, HTML, CSS, JavaScript**
- Developed a role-based gym management web application for administrators, trainers, and members.
- Implemented membership plans, trainer scheduling and booking workflows, and simulated wallet transactions.
- Integrated support tickets, notifications, admin analytics, and Excel report exports.
- Used MySQL to manage related records and built responsive pages for desktop and mobile browsers.

**注意：** 如果是小组项目，在 Resume 上写 Academic Group Project，并明确说明自己负责的模块。

**GitHub 链接格式：** `https://github.com/你的用户名/AF-Gym-Management-System`
