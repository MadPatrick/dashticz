<div class="trashlist">
	{{#each items as | item |}}
		<div class="{{item.rowClass}} trashline">
			<span class="trashcal" style="border-color:{{item.accent}}"><b>{{item.dayNum}}</b><i>{{item.monthShort}}</i></span>
			<span class="trashtype" style="color:{{item.accent}}">{{item.trashType}}</span>
			<span class="trashdate">{{item.trashDate}}</span>
		</div>
	{{/each}}
</div>