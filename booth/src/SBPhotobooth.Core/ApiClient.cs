using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text.Json;

namespace SBPhotobooth.Core;

/// <summary>Client for the SB Photobooth cloud API (/api/v1, PHP/MySQL production backend).
/// The booth NEVER talks to the cloud database directly — only through this client,
/// with a device token obtained from pairing.</summary>
public sealed class ApiClient
{
    private static readonly JsonSerializerOptions Json = new() { PropertyNameCaseInsensitive = true };
    private readonly HttpClient _http;

    public ApiClient(string baseUrl)
    {
        _http = new HttpClient { BaseAddress = new Uri(baseUrl.TrimEnd('/') + "/") };
        // The shared host varies responses by User-Agent and can serve an HTML
        // bot-check page to unknown agents (observed 2026-12-08: a .NET default
        // request intermittently got HTML instead of JSON). Identify ourselves.
        _http.DefaultRequestHeaders.UserAgent.ParseAdd("SBPhotobooth/1.0 (Windows booth)");
        _http.DefaultRequestHeaders.Accept.ParseAdd("application/json");
    }

    public string? DeviceToken { get; set; }
    public string? DeviceId { get; set; }

    private HttpRequestMessage Req(HttpMethod method, string path, object? body = null)
    {
        var r = new HttpRequestMessage(method, "api/v1/" + path);
        if (DeviceToken != null) r.Headers.Authorization = new AuthenticationHeaderValue("Bearer", DeviceToken);
        if (body != null) r.Content = JsonContent.Create(body, options: Json);
        return r;
    }

    private async Task<T> Send<T>(HttpRequestMessage req)
    {
        using var res = await _http.SendAsync(req);
        var text = await res.Content.ReadAsStringAsync();
        if (!res.IsSuccessStatusCode)
            throw new ApiException((int)res.StatusCode, text);
        return JsonSerializer.Deserialize<T>(text, Json) ?? throw new ApiException(0, "empty response");
    }

    /// <summary>Step 1 of pairing: the booth asks for a 6-digit code and shows it.</summary>
    public Task<DeviceCodeDto> RequestDeviceCodeAsync(string deviceName) =>
        Send<DeviceCodeDto>(Req(HttpMethod.Post, "auth/device-code", new { device_name = deviceName }));

    /// <summary>Download this device's events + templates (after pairing).</summary>
    public Task<SyncBundleDto> GetSyncBundleAsync() =>
        Send<SyncBundleDto>(Req(HttpMethod.Get, $"devices/{DeviceId}/sync-bundle"));

    /// <summary>Idempotent session sync: the server answers accepted / duplicates / errors
    /// per session id (errors are reported honestly since BUG-009 — never faked as duplicates).</summary>
    public Task<SyncResultDto> SyncSessionsAsync(IEnumerable<SessionSyncDto> sessions) =>
        Send<SyncResultDto>(Req(HttpMethod.Post, "sessions/sync", new { sessions = sessions.ToList() }));

    /// <summary>Upload the web copy of one capture (multipart). The server stores it
    /// under media/<event>/<session>/ and points the gallery at it; the original
    /// file never leaves the booth PC. Returns the public URL.</summary>
    public async Task<string> UploadMediaAsync(string sessionId, string captureId, byte[] jpeg)
    {
        using var form = new MultipartFormDataContent();
        form.Add(new StringContent(sessionId), "session_id");
        form.Add(new StringContent(captureId), "capture_id");
        var file = new ByteArrayContent(jpeg);
        file.Headers.ContentType = new MediaTypeHeaderValue("image/jpeg");
        form.Add(file, "file", captureId + ".jpg");
        var req = Req(HttpMethod.Post, "media/upload");
        req.Content = form;
        var res = await Send<MediaUploadDto>(req);
        return res.Url;
    }

    /// <summary>Create a share (email/qr). Idempotency key makes offline retries safe.</summary>
    public async Task<bool> CreateShareAsync(string sessionId, string channel, string? recipient, string idempotencyKey)
    {
        using var res = await _http.SendAsync(Req(HttpMethod.Post, "shares",
            new { session_id = sessionId, channel, recipient, idempotency_key = idempotencyKey }));
        return res.IsSuccessStatusCode; // 201 created or 200 duplicate — both fine
    }
}

public sealed class MediaUploadDto
{
    [System.Text.Json.Serialization.JsonPropertyName("url")] public string Url { get; set; } = "";
}

public sealed class ApiException : Exception
{
    public int Status { get; }
    public ApiException(int status, string body) : base($"API {status}: {body}") => Status = status;
}
