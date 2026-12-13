<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','session.driver'=>'array','cache.default'=>'array']);
Illuminate\Support\Facades\DB::purge('sqlite');app('session')->start();
$admin=Tests\Fixtures\MenuAccessData::seed();$service=app(App\Services\MenuAccess::class);
$role=Spatie\Permission\Models\Role::findByName('Verificador');
$service->save('role',$role->id,['menu.distribucion.routes'=>App\Services\MenuAccess::READ],0,$admin);
$user=Tests\Fixtures\MenuAccessData::user('Usuario de prueba',['Verificador']);
$user->forceFill(['username'=>'usuario.demo', 'credential_password'=>'test-password', 'training_username'=>'cap.usuario.demo', 'training_password'=>bcrypt('training-demo'), 'training_credential_password'=>'training-demo'])->save();
$otherUser=Tests\Fixtures\MenuAccessData::user('Otro usuario de prueba',['Verificador']);
$controller=app(App\Http\Controllers\Admin\MenuAccessController::class);
$accessData=$controller->data($service);
if (($argv[1]??'')==='readonly') $accessData['editable']=false;
app()->bind(App\View\Components\AdminLayout::class,fn()=>new Tests\Fixtures\HospitalCredentialList());
view()->share('errors',new Illuminate\Support\ViewErrorBag());
$view=($argv[1]??'')==='wizard'
    ? Illuminate\Support\Facades\Blade::render('<button data-open-personnel-create>Nuevo usuario</button>@include("admin.capacitaciones.partials.personnel-create-modal")@stack("css")@stack("js")', ['jobCatalog'=>App\Support\PersonnelPositions::catalog(),'laboratories'=>App\Models\Oncologicos\Laboratory::all(),'projects'=>[]])
    : (($argv[1]??'')==='directory'
        ? app(App\Http\Controllers\Admin\RoleController::class)->index(Illuminate\Http\Request::create('/admin/roles'))->getContent()
        : view('admin.permissions.matrix',['accessData'=>$accessData])->render());
$userData=$controller->user($user,$service)->getData(true);
echo json_encode(['html'=>$view,'data'=>$accessData,'user'=>$userData,'userId'=>$user->id,'otherUserId'=>$otherUser->id,'users'=>[$user->id=>$userData,$otherUser->id=>$controller->user($otherUser,$service)->getData(true)],'roleId'=>$role->id,'preview'=>['tree'=>App\Services\MenuAccess::tree(),'inherited'=>$service->inherited([$role]),'revision'=>$service->rolesRevision([$role]),'editable'=>true]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
