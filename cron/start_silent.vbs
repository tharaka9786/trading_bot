' Binance SMC Trading Bot - Silent Background Runner Launcher
' Launches cron\run_interactive.bat without any visible console window.

Set objShell = CreateObject("WScript.Shell")
Set objFSO = CreateObject("Scripting.FileSystemObject")

strScriptDir = objFSO.GetParentFolderName(WScript.ScriptFullName)
strBatchPath = strScriptDir & "\run_interactive.bat"

If Not objFSO.FileExists(strBatchPath) Then
    MsgBox "Unable to locate batch runner at: " & vbCrLf & strBatchPath, vbCritical, "Binance SMC Bot Error"
    WScript.Quit 1
End If

' Run in hidden window (0 = hidden, False = don't wait for completion)
objShell.Run Chr(34) & strBatchPath & Chr(34), 0, False

Set objShell = Nothing
Set objFSO = Nothing

