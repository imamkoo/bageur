package id.followtheline.bageur;

import android.graphics.Color;
import android.os.Bundle;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {

    @Override
    public void onCreate(Bundle savedInstanceState) {
        // Plugin lokal (bukan paket npm) harus didaftarkan sebelum bridge dibuat.
        registerPlugin(AppInstallSourcePlugin.class);
        super.onCreate(savedInstanceState);

        // Android 15+ memaksa edge-to-edge. Inset status bar ditangani oleh
        // lapisan web (--safe-area-inset-* dari Capacitor + CSS), jadi WebView
        // tidak diberi padding native agar tidak terjadi padding ganda.
        getBridge().getWebView().setBackgroundColor(Color.parseColor("#f8fafc"));

        // Ikon status bar dan navigation bar gelap agar terbaca di latar terang.
        WindowInsetsControllerCompat controller =
            WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        controller.setAppearanceLightStatusBars(true);
        controller.setAppearanceLightNavigationBars(true);
    }
}
