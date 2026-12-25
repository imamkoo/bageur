package id.followtheline.bageur;

import android.content.pm.PackageManager;
import android.os.Build;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.IntentSenderRequest;
import androidx.activity.result.contract.ActivityResultContracts;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.android.play.core.appupdate.AppUpdateManager;
import com.google.android.play.core.appupdate.AppUpdateManagerFactory;
import com.google.android.play.core.appupdate.AppUpdateOptions;
import com.google.android.play.core.install.model.AppUpdateType;
import com.google.android.play.core.install.model.UpdateAvailability;

/**
 * Sumber instalasi + in-app update Play Store.
 *
 * Dipakai untuk membedakan aplikasi yang dipasang dari Play Store
 * ("com.android.vending") dari sideload/APK langsung. Instalasi Play Store
 * tidak boleh mengunduh APK sendiri; pembaruan lewat Play In-App Update.
 */
@CapacitorPlugin(name = "AppInstallSource")
public class AppInstallSourcePlugin extends Plugin {

    private static final int RESULT_OK = -1;
    private static final int RESULT_CANCELED = 0;

    private ActivityResultLauncher<IntentSenderRequest> updateLauncher;
    private PluginCall pendingUpdateCall;

    @Override
    public void load() {
        updateLauncher = getActivity().registerForActivityResult(
            new ActivityResultContracts.StartIntentSenderForResult(),
            result -> {
                PluginCall call = pendingUpdateCall;
                pendingUpdateCall = null;
                if (call == null) {
                    return;
                }
                if (result.getResultCode() == RESULT_OK) {
                    JSObject data = new JSObject();
                    data.put("started", true);
                    call.resolve(data);
                } else if (result.getResultCode() == RESULT_CANCELED) {
                    call.reject("Pembaruan dibatalkan", "UPDATE_CANCELED");
                } else {
                    call.reject("Pembaruan Play Store gagal", "UPDATE_FAILED");
                }
            }
        );
    }

    @PluginMethod
    public void getInstaller(PluginCall call) {
        JSObject result = new JSObject();
        result.put("installer", readInstaller());
        call.resolve(result);
    }

    @PluginMethod
    public void getUpdateInfo(PluginCall call) {
        AppUpdateManager manager = AppUpdateManagerFactory.create(getContext());

        manager.getAppUpdateInfo().addOnSuccessListener(info -> {
            boolean available = info.updateAvailability() == UpdateAvailability.UPDATE_AVAILABLE
                && info.isUpdateTypeAllowed(AppUpdateType.IMMEDIATE);
            JSObject data = new JSObject();
            data.put("updateAvailable", available);
            call.resolve(data);
        }).addOnFailureListener(error -> {
            call.reject("Gagal memeriksa pembaruan Play Store", "UPDATE_CHECK_FAILED");
        });
    }

    @PluginMethod
    public void startInAppUpdate(PluginCall call) {
        AppUpdateManager manager = AppUpdateManagerFactory.create(getContext());
        pendingUpdateCall = call;

        manager.getAppUpdateInfo().addOnSuccessListener(info -> {
            boolean available = info.updateAvailability() == UpdateAvailability.UPDATE_AVAILABLE
                && info.isUpdateTypeAllowed(AppUpdateType.IMMEDIATE);
            if (!available) {
                pendingUpdateCall = null;
                call.reject("Pembaruan Play Store tidak tersedia", "UPDATE_NOT_AVAILABLE");
                return;
            }

            AppUpdateOptions options = AppUpdateOptions.newBuilder(AppUpdateType.IMMEDIATE).build();
            boolean started = manager.startUpdateFlowForResult(info, updateLauncher, options);
            if (!started) {
                pendingUpdateCall = null;
                call.reject("Gagal memulai pembaruan Play Store", "UPDATE_FAILED");
            }
        }).addOnFailureListener(error -> {
            pendingUpdateCall = null;
            call.reject("Gagal memeriksa pembaruan Play Store", "UPDATE_CHECK_FAILED");
        });
    }

    @SuppressWarnings("deprecation")
    private String readInstaller() {
        try {
            PackageManager pm = getContext().getPackageManager();
            String packageName = getContext().getPackageName();
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                String installer = pm.getInstallSourceInfo(packageName).getInstallingPackageName();
                return installer == null ? "" : installer;
            }
            String installer = pm.getInstallerPackageName(packageName);
            return installer == null ? "" : installer;
        } catch (Exception ex) {
            // Tanpa info installer kita anggap sideload; jangan blokir update.
            return "";
        }
    }
}
