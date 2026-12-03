@echo off
chcp 65001 >nul
title 安装「凌云科技终端有限公司」代码签名根证书
echo.
echo  即将把 publisher.cer 装进「当前用户 - 受信任的根证书」。
echo  系统会弹一个安全确认框，请点「是」。
echo.
certutil -addstore -user "Root" "%~dp0publisher.cer"
echo.
if %errorlevel%==0 (echo  安装成功。以后再运行本程序，发布者就显示「凌云科技终端有限公司」。) else (echo  安装未完成^(code=%errorlevel%^)，可重试或联系作者。)
echo.
pause