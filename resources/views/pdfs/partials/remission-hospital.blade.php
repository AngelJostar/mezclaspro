<table class="meta" style="table-layout:fixed;border-top:1px solid #356b91">
    <tr>
        <td style="width:38%;vertical-align:top;overflow-wrap:break-word">
            <strong>Hospital:</strong> {{ filled($recipientHospital?->name) ? $recipientHospital->name : 'Sin hospital registrado' }}
        </td>
        <td style="width:62%;vertical-align:top;overflow-wrap:break-word">
            <strong>Dirección:</strong> {{ filled($recipientHospital?->full_address) ? $recipientHospital->full_address : 'Sin dirección registrada' }}
        </td>
    </tr>
</table>
