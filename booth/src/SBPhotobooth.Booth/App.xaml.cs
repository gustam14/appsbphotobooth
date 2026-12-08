using System.IO;
using System.Windows;
using System.Windows.Threading;
using SBPhotobooth.Core;

namespace SBPhotobooth.Booth;

/// <summary>App-wide services (simple service holder — the skeleton keeps DI boring).</summary>
public static class Services
{
    public static string DataDir { get; } = Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "SBPhotobooth");
    public static LocalDb Db { get; private set; } = null!;
    public static ApiClient Api { get; private set; } = null!;
    public static SyncService Sync { get; private set; } = null!;
    public static ICameraProvider Camera { get; set; } = new SimulatedCameraProvider();

    public static void Init()
    {
        Directory.CreateDirectory(DataDir);
        Db = new LocalDb(Path.Combine(DataDir, "booth.db"));
        var apiUrl = Db.GetKv("api_url") ?? "https://app.sbphotobooth.my.id";
        Api = new ApiClient(apiUrl);
        Sync = new SyncService(Api, Db);
        Sync.RestorePairing();
    }
}

/// <summary>Startup is instrumented on purpose: a kiosk app that dies silently is
/// undebuggable at a venue. Every failure lands in startup.log AND a dialog.</summary>
public partial class App : Application
{
    private static string LogPath => Path.Combine(Services.DataDir, "startup.log");

    public static void Log(string message)
    {
        try
        {
            Directory.CreateDirectory(Services.DataDir);
            File.AppendAllText(LogPath, $"[{DateTime.Now:yyyy-MM-dd HH:mm:ss}] {message}\n");
        }
        catch { /* logging must never take the app down */ }
    }

    protected override void OnStartup(StartupEventArgs e)
    {
        DispatcherUnhandledException += OnDispatcherUnhandled;
        AppDomain.CurrentDomain.UnhandledException += (_, args) => Log("UNHANDLED: " + args.ExceptionObject);
        try
        {
            Log("startup: init services");
            Services.Init();
            Log("startup: services ok, creating main window");
            var window = new MainWindow();
            MainWindow = window;
            window.Show();
            Log("startup: main window shown");
        }
        catch (Exception ex)
        {
            Log("STARTUP FAILED: " + ex);
            MessageBox.Show("SB Photobooth could not start.\n\n" + ex.Message +
                            "\n\nDetails were written to:\n" + LogPath,
                            "SB Photobooth — startup error", MessageBoxButton.OK, MessageBoxImage.Error);
            Shutdown(1);
        }
        base.OnStartup(e);
    }

    private void OnDispatcherUnhandled(object sender, DispatcherUnhandledExceptionEventArgs args)
    {
        Log("DISPATCHER: " + args.Exception);
        MessageBox.Show("Something went wrong:\n\n" + args.Exception.Message +
                        "\n\nDetails were written to:\n" + LogPath,
                        "SB Photobooth", MessageBoxButton.OK, MessageBoxImage.Warning);
        args.Handled = true;
    }
}
