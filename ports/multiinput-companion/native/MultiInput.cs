// GNU GPL v3 or later. Optional Windows native messaging host for Octopus Learning Games.
// No local server, administrator rights, raw device paths sent outside the helper,
// input logs, keyboard hooks or network. A private random local salt supports
// site-scoped device pseudonyms for explicit reloading of a saved assignment.
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Runtime.InteropServices;
using System.Security.Cryptography;
using System.Text;
using System.Threading;
using System.Web.Script.Serialization;
using System.Windows.Forms;

internal static class Program {
    private static readonly Stream Input = Console.OpenStandardInput();
    private static readonly Stream Output = Console.OpenStandardOutput();
    private static readonly JavaScriptSerializer Json = new JavaScriptSerializer();

    private static byte[] ReadExact(int size) {
        byte[] data = new byte[size];
        int offset = 0;
        while (offset < size) {
            int n = Input.Read(data, offset, size - offset);
            if (n == 0) return null;
            offset += n;
        }
        return data;
    }

    private static Dictionary<string, object> ReadMessage() {
        byte[] header = ReadExact(4);
        if (header == null) return null;
        int length = BitConverter.ToInt32(header, 0);
        if (length <= 0 || length > 4096) return null;
        byte[] payload = ReadExact(length);
        return payload == null ? null : Json.Deserialize<Dictionary<string, object>>(Encoding.UTF8.GetString(payload));
    }

    internal static void Send(object message) {
        byte[] payload = Encoding.UTF8.GetBytes(Json.Serialize(message));
        Output.Write(BitConverter.GetBytes(payload.Length), 0, 4);
        Output.Write(payload, 0, payload.Length);
        Output.Flush();
    }

    [STAThread]
    private static void Main(string[] args) {
        // Installer-only parser verification. No window creation, input capture or network.
        if (args.Length == 1 && args[0] == "--selftest") {
            try {
                MousePacket.SelfTest();
                Capture.SelfTestMouseSources();
                DeviceIdentity.SelfTest();
                Console.WriteLine("MultiInput mouse parser self-test: PASS");
            } catch (Exception e) {
                Console.Error.WriteLine("MultiInput mouse parser self-test: FAIL: " + e.Message);
                Environment.ExitCode = 1;
            }
            return;
        }
        try {
            Dictionary<string, object> request = ReadMessage();
            object kind, mouse, keyboard, touchpad, scopeValue, restoreValue;
            if (request == null || !request.TryGetValue("type", out kind)) return;
            // A version probe must never register Raw Input devices or start a message pump.
            if (Object.Equals(kind, "status")) {
                Send(new { type = "status", version = "1.5.0" });
                return;
            }
            if (!Object.Equals(kind, "start") ||
                !request.TryGetValue("mice", out mouse) || !(mouse is bool) ||
                !request.TryGetValue("keyboards", out keyboard) || !(keyboard is bool) ||
                (!(bool)mouse && !(bool)keyboard)) return;
            // Anonymous Raw Input is opt-in and only available in a mouse session.
            bool allowTouchpad = (bool)mouse && request.TryGetValue("touchpad", out touchpad) &&
                Object.Equals(touchpad, true);
            string scope = request.TryGetValue("scope", out scopeValue) ? scopeValue as string : null;
            bool restore = request.TryGetValue("restore", out restoreValue) && Object.Equals(restoreValue, true);
            using (Capture capture = new Capture((bool)mouse, (bool)keyboard, allowTouchpad, scope)) {
                if (!capture.Start()) {
                    Send(new { type = "error" });
                    return;
                }
                // Normal calibration keeps its existing first-observed device indices.
                // Only an explicit restore enumerates and matches connected sources.
                Send(new { type = "ready", touchpad = allowTouchpad,
                    inventory = restore ? capture.DescribeSources() : null });
                // A disconnected extension closes the pipe. Stop the message pump immediately.
                Thread reader = new Thread(delegate() {
                    try { ReadMessage(); } catch { }
                    capture.RequestStop();
                });
                reader.IsBackground = true;
                reader.Start();
                Application.Run();
            }
        } catch {
            try { Send(new { type = "error" }); } catch { }
        }
    }
}

// Hardware interface names never leave this process. A random per-user key
// and a browser-verified site scope make stable local, site-specific pseudonyms.
internal sealed class DeviceIdentity {
    private const uint RIDI_DEVICENAME = 0x20000007;
    private readonly byte[] key;
    private readonly string scope;

    [DllImport("user32.dll", EntryPoint = "GetRawInputDeviceInfoW", CharSet = CharSet.Unicode, ExactSpelling = true, SetLastError = true)]
    private static extern uint GetRawInputDeviceInfo(IntPtr device, uint command, IntPtr data, ref uint size);

    internal DeviceIdentity(string siteScope) {
        scope = !String.IsNullOrEmpty(siteScope) && siteScope.Length <= 1024 ? siteScope : null;
        key = scope == null ? null : LoadKey();
    }

    private static byte[] LoadKey() {
        try {
            string root = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                "mmoGame", "MultiInput");
            Directory.CreateDirectory(root);
            string file = Path.Combine(root, "assignment.key");
            if (!File.Exists(file)) {
                byte[] candidate = new byte[32];
                using (RandomNumberGenerator random = RandomNumberGenerator.Create()) random.GetBytes(candidate);
                try {
                    using (FileStream stream = new FileStream(file, FileMode.CreateNew, FileAccess.Write, FileShare.None)) {
                        stream.Write(candidate, 0, candidate.Length);
                        stream.Flush();
                    }
                } catch (IOException) {
                    // Another browser could have initialized the key concurrently.
                    if (!File.Exists(file)) return null;
                }
            }
            byte[] stored = File.ReadAllBytes(file);
            return stored.Length == 32 ? stored : null;
        } catch { return null; } // Ordinary assignment still works without a key.
    }

    private static string Token(byte[] secret, string site, string kind, string path) {
        using (HMACSHA256 hmac = new HMACSHA256(secret)) {
            byte[] digest = hmac.ComputeHash(Encoding.UTF8.GetBytes(site + "\0" + kind + "\0" + path));
            return BitConverter.ToString(digest).Replace("-", "").ToLowerInvariant();
        }
    }

    private static string DeviceName(IntPtr device) {
        uint chars = 0;
        if (GetRawInputDeviceInfo(device, RIDI_DEVICENAME, IntPtr.Zero, ref chars) == UInt32.MaxValue ||
                chars == 0 || chars > 4096) return null;
        uint capacity = chars;
        IntPtr buffer = Marshal.AllocHGlobal(checked((int)(capacity + 1) * 2));
        try {
            Marshal.Copy(new byte[checked((int)(capacity + 1) * 2)], 0, buffer, checked((int)(capacity + 1) * 2));
            if (GetRawInputDeviceInfo(device, RIDI_DEVICENAME, buffer, ref chars) == UInt32.MaxValue ||
                    chars > capacity) return null;
            string name = Marshal.PtrToStringUni(buffer, (int)capacity);
            int end = name.IndexOf('\0');
            if (end >= 0) name = name.Substring(0, end);
            return String.IsNullOrEmpty(name) ? null : name.ToUpperInvariant();
        } finally { Marshal.FreeHGlobal(buffer); }
    }

    internal string ForSource(IntPtr device, string kind) {
        if (key == null) return null;
        try {
            string name = device == IntPtr.Zero ? (kind == "mouse" ? "anonymous-touchpad" : null) : DeviceName(device);
            return name == null ? null : Token(key, scope, kind, name);
        } catch { return null; }
    }

    internal static void SelfTest() {
        byte[] secret = new byte[32];
        string token = Token(secret, "https://a.example/moodle", "mouse", "DEVICE-A");
        if (token.Length != 64 || token != Token(secret, "https://a.example/moodle", "mouse", "DEVICE-A") ||
            token == Token(secret, "https://b.example/moodle", "mouse", "DEVICE-A") ||
            token == Token(secret, "https://a.example/moodle", "keyboard", "DEVICE-A") ||
            token == Token(secret, "https://a.example/moodle", "mouse", "DEVICE-B"))
            throw new InvalidOperationException("site-scoped identity");
    }
}

// RAWMOUSE's buttons union is DWORD-aligned on both x86 and x64.
internal struct MousePacket {
    internal const int Size = 24;
    internal int Flags, Buttons, X, Y;
    internal bool Absolute { get { return (Flags & 1) != 0; } }
    internal bool VirtualDesktop { get { return (Flags & 2) != 0; } }
    internal bool LeftDown { get { return (Buttons & 1) != 0; } }
    internal bool LeftUp { get { return (Buttons & 2) != 0; } }

    internal static MousePacket Read(IntPtr body) {
        return new MousePacket {
            Flags = (ushort)Marshal.ReadInt16(body, 0),
            Buttons = (ushort)Marshal.ReadInt16(body, 4),
            X = Marshal.ReadInt32(body, 12),
            Y = Marshal.ReadInt32(body, 16)
        };
    }

    // Absolute reports use a normalized 0..65535 coordinate space. Convert it
    // to pixels before taking an independent, device-local difference.
    internal static int Pixel(int position, int dimension) {
        long bounded = Math.Max(0L, Math.Min(65535L, position));
        return (int)(bounded * Math.Max(1, dimension - 1) / 65535L);
    }

    internal static void SelfTest() {
        IntPtr raw = Marshal.AllocHGlobal(Size);
        try {
            Marshal.Copy(new byte[Size], 0, raw, Size);
            Marshal.WriteInt16(raw, 4, 1);
            Marshal.WriteInt32(raw, 12, -30);
            Marshal.WriteInt32(raw, 16, 17);
            MousePacket relative = Read(raw);
            if (relative.Absolute || !relative.LeftDown || relative.LeftUp || relative.X != -30 || relative.Y != 17)
                throw new InvalidOperationException("relative mouse button/motion");
            Marshal.WriteInt16(raw, 0, 3);
            Marshal.WriteInt16(raw, 4, 3);
            Marshal.WriteInt32(raw, 12, 65535);
            Marshal.WriteInt32(raw, 16, 0);
            MousePacket absolute = Read(raw);
            if (!absolute.Absolute || !absolute.VirtualDesktop || !absolute.LeftDown || !absolute.LeftUp ||
                Pixel(absolute.X, 1920) != 1919 || Pixel(absolute.Y, 1080) != 0 ||
                Pixel(32768, 1921) != 960 || Pixel(-1, 100) != 0)
                throw new InvalidOperationException("absolute mouse button/motion");
        } finally { Marshal.FreeHGlobal(raw); }
    }
}

internal sealed class Capture : NativeWindow, IDisposable {
    private const int WM_INPUT = 0x00FF, WM_INPUT_DEVICE_CHANGE = 0x00FE, WM_STOP = 0x8001;
    private const uint RID_INPUT = 0x10000003, RIDEV_INPUTSINK = 0x100, RIDEV_DEVNOTIFY = 0x2000, RIDEV_REMOVE = 1;
    private readonly Dictionary<IntPtr, int> mice = new Dictionary<IntPtr, int>();
    private readonly Dictionary<IntPtr, int> keyboards = new Dictionary<IntPtr, int>();
    private readonly Dictionary<int, string> mouseTokens = new Dictionary<int, string>();
    private readonly Dictionary<int, string> keyboardTokens = new Dictionary<int, string>();
    private readonly HashSet<IntPtr> observedMice = new HashSet<IntPtr>();
    private readonly DeviceIdentity identity;
    private readonly Dictionary<IntPtr, HashSet<int>> held = new Dictionary<IntPtr, HashSet<int>>();
    private readonly Dictionary<int, Motion> moves = new Dictionary<int, Motion>();
    private readonly Dictionary<int, AbsoluteMotion> absolutePositions = new Dictionary<int, AbsoluteMotion>();
    private int rawMousePackets, mousePresses, mouseUnidentified, mouseAbsolutePackets, rawReadErrors, diagnosticTicks;
    // Identified devices use indices 0..31; one opt-in merged anonymous source
    // uses a reserved index. It can never create more than one student position.
    internal const int AnonymousMouseIndex = 32;
    private readonly bool useMouse, useKeyboard, useTouchpad;
    private int acceptedAnonymousPackets;
    private readonly IntPtr foreground;
    private readonly System.Windows.Forms.Timer tick;
    private bool running;
    private struct Motion { public int X, Y; }
    private struct AbsoluteMotion { public int X, Y; public bool Virtual; }
    [StructLayout(LayoutKind.Sequential)]
    private struct Device {
        public ushort Page, Usage;
        public uint Flags;
        public IntPtr Target;
    }
    [StructLayout(LayoutKind.Sequential)]
    private struct Header {
        public uint Type, Size;
        public IntPtr Device, WParam;
    }

    [StructLayout(LayoutKind.Sequential)]
    private struct RawDeviceListEntry {
        public IntPtr Handle;
        public uint Type;
    }

    [DllImport("user32.dll", SetLastError = true)]
    private static extern uint GetRawInputDeviceList(IntPtr list, ref uint count, uint entrySize);
    [DllImport("user32.dll", SetLastError = true)]
    private static extern bool RegisterRawInputDevices([In] Device[] devices, uint count, uint size);
    [DllImport("user32.dll", SetLastError = true)]
    private static extern uint GetRawInputData(IntPtr raw, uint command, IntPtr data, ref uint size, uint headerSize);
    [DllImport("user32.dll")]
    private static extern IntPtr GetForegroundWindow();
    [DllImport("user32.dll")]
    private static extern uint GetWindowThreadProcessId(IntPtr window, out uint process);
    [DllImport("user32.dll")]
    private static extern IntPtr GetKeyboardLayout(uint thread);
    [DllImport("user32.dll", CharSet = CharSet.Unicode)]
    private static extern int ToUnicodeEx(uint vk, uint scan, byte[] keys, StringBuilder chars, int size, uint flags, IntPtr layout);
    [DllImport("user32.dll")]
    private static extern bool PostMessage(IntPtr window, int message, IntPtr wparam, IntPtr lparam);

    internal Capture(bool mouse, bool keyboard, bool touchpad, string scope) {
        useMouse = mouse;
        useKeyboard = keyboard;
        useTouchpad = mouse && touchpad;
        identity = new DeviceIdentity(scope);
        foreground = GetForegroundWindow();
        CreateParams parameters = new CreateParams();
        parameters.Parent = new IntPtr(-3); // HWND_MESSAGE: no visible window.
        CreateHandle(parameters);
        tick = new System.Windows.Forms.Timer();
        tick.Interval = 16;
        tick.Tick += delegate {
            try {
                if (!Focused()) End(true);
                else {
                    FlushAll();
                    if (useMouse && ++diagnosticTicks >= 32) {
                        diagnosticTicks = 0;
                        SendMouseInfo();
                    }
                }
            } catch { End(false); }
        };
    }

    private bool Focused() {
        // Do not process input if the user switches away, including another browser window.
        return running && foreground != IntPtr.Zero && foreground == GetForegroundWindow();
    }

    private Device[] Devices(uint flags, IntPtr target) {
        List<Device> list = new List<Device>();
        if (useMouse) list.Add(new Device { Page = 1, Usage = 2, Flags = flags, Target = target });
        if (useKeyboard) list.Add(new Device { Page = 1, Usage = 6, Flags = flags, Target = target });
        return list.ToArray();
    }

    internal bool Start() {
        uint pid;
        GetWindowThreadProcessId(foreground, out pid);
        if (pid == 0) return false;
        string name = Process.GetProcessById((int)pid).ProcessName.ToLowerInvariant();
        if (name != "chrome" && name != "msedge") return false;
        Device[] list = Devices(RIDEV_INPUTSINK | RIDEV_DEVNOTIFY, Handle);
        running = RegisterRawInputDevices(list, (uint)list.Length, (uint)Marshal.SizeOf(typeof(Device)));
        if (running) tick.Start();
        return running;
    }

    internal void RequestStop() {
        if (Handle != IntPtr.Zero) PostMessage(Handle, WM_STOP, IntPtr.Zero, IntPtr.Zero);
    }

    private void End(bool notify) {
        if (!running) return;
        running = false;
        tick.Stop();
        Device[] list = Devices(RIDEV_REMOVE, IntPtr.Zero);
        RegisterRawInputDevices(list, (uint)list.Length, (uint)Marshal.SizeOf(typeof(Device)));
        moves.Clear();
        absolutePositions.Clear();
        held.Clear();
        if (notify) {
            try { Program.Send(new { type = "disconnect" }); } catch { }
        }
        Application.ExitThread();
    }

    public void Dispose() {
        End(false);
        tick.Dispose();
        DestroyHandle();
    }

    private static int Index(Dictionary<IntPtr, int> devices, IntPtr device) {
        if (device == IntPtr.Zero) return -1; // No usable independent hardware identity.
        int index;
        if (!devices.TryGetValue(device, out index)) {
            if (devices.Count >= 32) return -1;
            index = devices.Count;
            devices.Add(device, index);
        }
        return index;
    }

    private static int MouseSourceIndex(Dictionary<IntPtr, int> devices, IntPtr device, bool allowAnonymous) {
        if (device == IntPtr.Zero) return allowAnonymous ? AnonymousMouseIndex : -1;
        return Index(devices, device);
    }

    private string RememberToken(Dictionary<int, string> tokens, int index, IntPtr device, string kind) {
        string token;
        if (!tokens.TryGetValue(index, out token)) {
            token = identity.ForSource(device, kind);
            tokens[index] = token;
        }
        return token;
    }

    internal List<object> DescribeSources() {
        List<object> result = new List<object>();
        uint count = 0, entrySize = (uint)Marshal.SizeOf(typeof(RawDeviceListEntry));
        if (GetRawInputDeviceList(IntPtr.Zero, ref count, entrySize) != UInt32.MaxValue && count > 0 && count <= 1024) {
            uint capacity = count;
            IntPtr buffer = Marshal.AllocHGlobal(checked((int)(count * entrySize)));
            try {
                uint read = GetRawInputDeviceList(buffer, ref count, entrySize);
                if (read != UInt32.MaxValue && read <= capacity) {
                    for (int i = 0; i < (int)read; i++) {
                        RawDeviceListEntry entry = (RawDeviceListEntry)Marshal.PtrToStructure(
                            IntPtr.Add(buffer, i * (int)entrySize), typeof(RawDeviceListEntry));
                        if (entry.Handle == IntPtr.Zero) continue;
                        if (entry.Type == 0 && useMouse) {
                            int index = Index(mice, entry.Handle);
                            if (index < 0) continue;
                            string token = RememberToken(mouseTokens, index, entry.Handle, "mouse");
                            if (token != null) result.Add(new { kind = "mouse", device = index, token = token });
                        } else if (entry.Type == 1 && useKeyboard) {
                            int index = Index(keyboards, entry.Handle);
                            if (index < 0) continue;
                            string token = RememberToken(keyboardTokens, index, entry.Handle, "keyboard");
                            if (token != null) result.Add(new { kind = "keyboard", device = index, token = token });
                        }
                    }
                }
            } finally { Marshal.FreeHGlobal(buffer); }
        }
        if (useTouchpad) {
            string token = RememberToken(mouseTokens, AnonymousMouseIndex, IntPtr.Zero, "mouse");
            if (token != null) result.Add(new { kind = "mouse", device = AnonymousMouseIndex, token = token });
        }
        return result;
    }

    internal static void SelfTestMouseSources() {
        Dictionary<IntPtr, int> devices = new Dictionary<IntPtr, int>();
        if (MouseSourceIndex(devices, IntPtr.Zero, false) != -1 ||
            MouseSourceIndex(devices, new IntPtr(123), true) != 0 ||
            MouseSourceIndex(devices, IntPtr.Zero, true) != AnonymousMouseIndex ||
            MouseSourceIndex(devices, new IntPtr(456), true) != 1 ||
            MouseSourceIndex(devices, IntPtr.Zero, true) != AnonymousMouseIndex ||
            devices.Count != 2 || devices.ContainsKey(IntPtr.Zero) ||
            MouseSourceIndex(devices, IntPtr.Zero, false) != -1)
            throw new InvalidOperationException("mouse source isolation");
        for (int i = 2; i < AnonymousMouseIndex; i++) {
            if (MouseSourceIndex(devices, new IntPtr(1000 + i), true) != i)
                throw new InvalidOperationException("identified source indices");
        }
        if (MouseSourceIndex(devices, new IntPtr(2000), true) != -1 ||
            MouseSourceIndex(devices, IntPtr.Zero, true) != AnonymousMouseIndex ||
            devices.Count != AnonymousMouseIndex)
            throw new InvalidOperationException("anonymous index collision");
    }

    protected override void WndProc(ref Message message) {
        try {
            if (message.Msg == WM_STOP) End(false);
            else if (message.Msg == WM_INPUT_DEVICE_CHANGE && message.WParam.ToInt64() == 2 &&
                     (mice.ContainsKey(message.LParam) || keyboards.ContainsKey(message.LParam))) End(true);
            else if (message.Msg == WM_INPUT && Focused()) Raw(message.LParam);
        } catch { End(false); }
        base.WndProc(ref message);
    }

    private static void Increment(ref int value) {
        if (value < 999999) value++;
    }

    private void SendMouseInfo() {
        // Only aggregate session-local diagnostic counts; no hardware IDs,
        // coordinates, individual key events, persistence or network.
        Program.Send(new { type = "mouseinfo", packets = rawMousePackets, devices = observedMice.Count,
            presses = mousePresses, unidentified = mouseUnidentified, absolute = mouseAbsolutePackets,
            errors = rawReadErrors, touchpad = acceptedAnonymousPackets });
    }

    private void Raw(IntPtr handle) {
        uint size = 0, headerSize = (uint)Marshal.SizeOf(typeof(Header));
        if (GetRawInputData(handle, RID_INPUT, IntPtr.Zero, ref size, headerSize) == UInt32.MaxValue ||
                size < headerSize || size > 4096) {
            Increment(ref rawReadErrors);
            return;
        }
        IntPtr raw = Marshal.AllocHGlobal((int)size);
        try {
            uint capacity = size;
            uint copied = GetRawInputData(handle, RID_INPUT, raw, ref size, headerSize);
            if (copied == UInt32.MaxValue || copied < headerSize || copied > capacity) {
                Increment(ref rawReadErrors);
                return;
            }
            Header h = (Header)Marshal.PtrToStructure(raw, typeof(Header));
            IntPtr body = IntPtr.Add(raw, (int)headerSize);
            if (h.Type == 0 && useMouse) {
                Increment(ref rawMousePackets);
                if (copied >= headerSize + MousePacket.Size) Mouse(h.Device, body);
                else Increment(ref rawReadErrors);
            } else if (h.Type == 1 && useKeyboard) {
                if (copied >= headerSize + 16) Keyboard(h.Device, body);
                else Increment(ref rawReadErrors);
            }
        } finally { Marshal.FreeHGlobal(raw); }
    }

    private void Flush(int index, int button) {
        Motion m;
        moves.TryGetValue(index, out m);
        moves.Remove(index);
        if (m.X != 0 || m.Y != 0 || button != 0) {
            string token;
            mouseTokens.TryGetValue(index, out token);
            Program.Send(new { type = "mouse", device = index, dx = m.X, dy = m.Y, button = button, token = token });
        }
    }

    private void FlushAll() {
        foreach (int index in new List<int>(moves.Keys)) Flush(index, 0);
    }

    private void Mouse(IntPtr device, IntPtr raw) {
        MousePacket packet = MousePacket.Read(raw);
        if (packet.Absolute) Increment(ref mouseAbsolutePackets);
        if (packet.LeftDown) Increment(ref mousePresses);
        if (device == IntPtr.Zero) Increment(ref mouseUnidentified);
        else if (observedMice.Count < 32) observedMice.Add(device);
        int index = MouseSourceIndex(mice, device, useTouchpad);
        if (index < 0) return;
        // A zero handle does not prove a specific physical device. In opt-in
        // mode all such reports are treated as ONE merged anonymous source.
        if (index == AnonymousMouseIndex) Increment(ref acceptedAnonymousPackets);
        RememberToken(mouseTokens, index, device, "mouse");
        int dx = packet.X, dy = packet.Y;
        if (packet.Absolute) {
            // Earlier versions discarded all absolute packets, including clicks.
            // Keep each device's baseline separate and preserve button transitions.
            int width = packet.VirtualDesktop ? SystemInformation.VirtualScreen.Width : SystemInformation.PrimaryMonitorSize.Width;
            int height = packet.VirtualDesktop ? SystemInformation.VirtualScreen.Height : SystemInformation.PrimaryMonitorSize.Height;
            AbsoluteMotion current = new AbsoluteMotion { X = MousePacket.Pixel(packet.X, width),
                Y = MousePacket.Pixel(packet.Y, height), Virtual = packet.VirtualDesktop };
            AbsoluteMotion previous;
            if (absolutePositions.TryGetValue(index, out previous) && previous.Virtual == current.Virtual) {
                dx = current.X - previous.X;
                dy = current.Y - previous.Y;
            } else {
                dx = 0;
                dy = 0;
            }
            absolutePositions[index] = current;
        } else {
            absolutePositions.Remove(index);
        }
        Motion m;
        moves.TryGetValue(index, out m);
        m.X = (int)Math.Max(-32767L, Math.Min(32767L, (long)m.X + dx));
        m.Y = (int)Math.Max(-32767L, Math.Min(32767L, (long)m.Y + dy));
        moves[index] = m;
        if (packet.LeftDown) Flush(index, 1);
        if (packet.LeftUp) Flush(index, -1);
    }

    private void Keyboard(IntPtr device, IntPtr raw) {
        int index = Index(keyboards, device);
        if (index < 0) return;
        int scan = (ushort)Marshal.ReadInt16(raw, 0);
        int flags = (ushort)Marshal.ReadInt16(raw, 2);
        int vk = (ushort)Marshal.ReadInt16(raw, 6);
        if (vk == 255 || scan == 0) return;
        HashSet<int> keys;
        if (!held.TryGetValue(device, out keys)) {
            keys = new HashSet<int>();
            held.Add(device, keys);
        }
        if ((flags & 1) != 0) { keys.Remove(vk); return; }
        if (!keys.Add(vk)) return; // A held key does not submit repeatedly.
        // Ignore common Windows shortcuts and all modifier/control keys.
        foreach (int modifier in new[] { 0x11, 0x12, 0x5B, 0x5C, 0xA2, 0xA3, 0xA4, 0xA5 })
            if (keys.Contains(modifier)) return;
        string key = null, code = null;
        if (vk >= 0x30 && vk <= 0x39) { key = ((char)vk).ToString(); code = "Digit" + key; }
        else if (vk >= 0x60 && vk <= 0x69) { key = (vk - 0x60).ToString(); code = "Numpad" + key; }
        else if (vk >= 0x41 && vk <= 0x5A) {
            code = "Key" + (char)vk;
            // Respect the current Windows input layout, including Greek, without recording text.
            uint pid;
            uint thread = GetWindowThreadProcessId(foreground, out pid);
            StringBuilder output = new StringBuilder(8);
            int length = ToUnicodeEx((uint)vk, (uint)scan, new byte[256], output, output.Capacity, 4,
                GetKeyboardLayout(thread));
            key = length == 1 && Char.IsLetter(output[0]) ? output[0].ToString() : ((char)vk).ToString().ToLowerInvariant();
        } else {
            switch (vk) {
                case 0x0D: key = "Enter"; code = (flags & 2) != 0 ? "NumpadEnter" : "Enter"; break;
                case 0x09: key = code = "Tab"; break;
                case 0x08: key = code = "Backspace"; break;
                case 0x2E: key = code = "Delete"; break;
                case 0x20: key = " "; code = "Space"; break;
                case 0x25: key = code = "ArrowLeft"; break;
                case 0x26: key = code = "ArrowUp"; break;
                case 0x27: key = code = "ArrowRight"; break;
                case 0x28: key = code = "ArrowDown"; break;
            }
        }
        if (key != null) {
            string token = RememberToken(keyboardTokens, index, device, "keyboard");
            Program.Send(new { type = "key", device = index, key = key, code = code, token = token });
        }
    }
}
