// Core smoke test: LocalDb round-trip, simulated camera frames, and a live
// device-code request against the staging API. Run: dotnet run --project tests/SBPhotobooth.CoreSmoke
using SBPhotobooth.Core;

var failures = 0;
void Check(string name, bool ok) { Console.WriteLine((ok ? "PASS " : "FAIL ") + name); if (!ok) failures++; }

var dir = Path.Combine(Path.GetTempPath(), "sbpb-smoke-" + Guid.NewGuid().ToString("n")[..8]);
var db = new LocalDb(Path.Combine(dir, "booth.db"));
db.UpsertEvents(new[] { new EventDto { Id = Guid.NewGuid().ToString(), Name = "Smoke Event", Status = "published" } });
var events = db.ListEvents();
Check("LocalDb event round-trip", events.Count == 1 && events[0].Name == "Smoke Event");
var evId = events[0].Id;
var seq = db.NextSequence(evId);
var sess = new LocalSession { EventId = evId, LocalSequence = seq, CapturePaths = new() { "a.jpg", "b.jpg" } };
db.SaveSession(sess);
Check("LocalDb session saved + unsynced", db.UnsyncedSessions().Count == 1);
db.MarkSynced(new[] { sess.Id });
Check("LocalDb mark synced", db.UnsyncedSessions().Count == 0);
db.SetKv("k", "v");
Check("LocalDb kv", db.GetKv("k") == "v");
var caps = db.GetCaptures(sess.Id);
Check("LocalDb captures round-trip (ids + paths)", caps.Count == 2 && caps[0].Path == "a.jpg" && caps.All(c => c.Id.Length == 36));
Check("LocalDb AllCaptures", db.AllCaptures().Count == 2);
using (var bmp = new SkiaSharp.SKBitmap(2400, 1600))
{
    bmp.Erase(SkiaSharp.SKColors.SteelBlue);
    using var img = SkiaSharp.SKImage.FromBitmap(bmp);
    using var enc = img.Encode(SkiaSharp.SKEncodedImageFormat.Jpeg, 95);
    var web = WebCopy.Make(enc.ToArray());
    using var chk = SkiaSharp.SKBitmap.Decode(web);
    Check("WebCopy downscales to <=1600px JPEG", chk != null && chk.Width == 1600 && web[0] == 0xFF && web[1] == 0xD8);
}

using var cam = new SimulatedCameraProvider();
await cam.StartLiveViewAsync(CancellationToken.None);
await Task.Delay(300);
var frame = cam.LatestFrame;
Check("Simulated camera live frame is JPEG", frame != null && frame.Length > 1000 && frame[0] == 0xFF && frame[1] == 0xD8); if (frame == null) Console.WriteLine("  live error: " + (cam as SimulatedCameraProvider)?.LastError);
var still = await cam.CaptureAsync(CancellationToken.None);
Check("Simulated camera still is JPEG", still.Length > 1000 && still[0] == 0xFF && still[1] == 0xD8);
await cam.StopLiveViewAsync();

var api = new ApiClient("https://app.sbphotobooth.my.id");
try
{
    var code = await api.RequestDeviceCodeAsync("smoke-test-booth");
    Check("Live API device-code is 6 digits", code.Code.Length == 6 && code.Code.All(char.IsDigit));
}
catch (Exception ex) { Check("Live API device-code (" + ex.Message.Split(':')[0] + ")", false); }

Console.WriteLine(failures == 0 ? "ALL PASS" : $"{failures} FAILED");
return failures;
