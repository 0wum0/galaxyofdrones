<select class="form-control d-inline-block w-auto" name="mail" aria-label="E-Mail">
    @if ($isOptional)
        <option value="">Ohne E-Mail</option>
    @endif
    <option value="wanted">E-Mail an alle, die E-Mails eingeschaltet haben</option>
    <option value="all">E-Mail an alle (wichtig für das Konto)</option>
</select>
